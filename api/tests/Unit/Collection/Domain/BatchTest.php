<?php

declare(strict_types=1);

namespace App\Tests\Unit\Collection\Domain;

use App\Collection\Domain\Batch;
use App\Collection\Domain\BatchId;
use App\Collection\Domain\BatchKind;
use App\Collection\Domain\Exception\BatchAlreadyUndone;
use App\Collection\Domain\Exception\BatchNotUndoable;
use App\Collection\Domain\Exception\InvalidDelta;
use App\Collection\Domain\Language;
use PHPUnit\Framework\TestCase;

final class BatchTest extends TestCase
{
    private const USER = '0199aaaa-bbbb-7ccc-8ddd-eeeeffff0001';
    private const SET = '0199aaaa-bbbb-7ccc-8ddd-000000000001';
    private const PRINTING = '0199aaaa-bbbb-7ccc-8ddd-0000000000a1';
    private const REQUEST = '0199aaaa-bbbb-7ccc-8ddd-0000000000f1';

    public function test_open_creates_a_batch_without_movements(): void
    {
        $at = new \DateTimeImmutable('2026-12-20 10:00:00+00:00');

        $batch = Batch::open(strtoupper(self::USER), BatchKind::QuickEntry, strtoupper(self::SET), strtoupper(self::REQUEST), $at);

        self::assertSame(self::USER, $batch->userId());
        self::assertSame(BatchKind::QuickEntry, $batch->kind());
        self::assertSame(self::SET, $batch->setId());
        self::assertSame(self::REQUEST, $batch->clientRequestId());
        self::assertSame($at, $batch->createdAt());
        self::assertSame([], $batch->movements());
        self::assertNull($batch->undoneAt());
        self::assertNull($batch->undoBatchId());
        self::assertTrue($batch->canBeUndone());
        self::assertFalse($batch->id()->equals(Batch::open(self::USER, BatchKind::QuickEntry, null, null, $at)->id()));
    }

    public function test_set_and_client_request_are_optional(): void
    {
        $batch = Batch::open(self::USER, BatchKind::Adjustment, null, null, new \DateTimeImmutable());

        self::assertNull($batch->setId());
        self::assertNull($batch->clientRequestId());
    }

    public function test_record_appends_movements_in_order_with_the_batch_date(): void
    {
        $at = new \DateTimeImmutable('2026-12-20 10:00:00+00:00');
        $batch = Batch::open(self::USER, BatchKind::Adjustment, null, null, $at);

        $first = $batch->record(strtoupper(self::PRINTING), Language::French, -5, -2);
        $second = $batch->record(self::PRINTING, Language::English, -1, 0);

        self::assertSame([$first, $second], $batch->movements());
        self::assertTrue($first->batchId()->equals($batch->id()));
        self::assertSame(self::USER, $first->userId());
        self::assertSame(self::PRINTING, $first->printingId());
        self::assertSame(Language::French, $first->language());
        self::assertSame(-5, $first->requestedDelta());
        self::assertSame(-2, $first->appliedDelta());
        self::assertSame($at, $first->at());
        self::assertSame(0, $second->appliedDelta());
        self::assertFalse($first->id()->equals($second->id()));
    }

    public function test_a_movement_applies_at_most_what_was_requested_in_the_same_direction(): void
    {
        $batch = Batch::open(self::USER, BatchKind::Adjustment, null, null, new \DateTimeImmutable());
        self::assertSame(3, $batch->record(self::PRINTING, Language::French, 3, 3)->appliedDelta());
        self::assertSame(0, $batch->record(self::PRINTING, Language::French, 3, 0)->appliedDelta());
        self::assertSame(-3, $batch->record(self::PRINTING, Language::French, -3, -3)->appliedDelta());

        foreach ([[0, 0], [3, 4], [3, -1], [-3, -4], [-3, 1]] as [$requested, $applied]) {
            try {
                $batch->record(self::PRINTING, Language::French, $requested, $applied);
                self::fail(\sprintf('movement %d/%d accepted', $requested, $applied));
            } catch (InvalidDelta) {
                self::addToAssertionCount(1);
            }
        }
        self::assertCount(3, $batch->movements());
    }

    public function test_record_undo_marks_the_batch(): void
    {
        $batch = Batch::open(self::USER, BatchKind::QuickEntry, self::SET, null, new \DateTimeImmutable('2026-12-20 10:00:00+00:00'));
        $undo = BatchId::generate();
        $at = new \DateTimeImmutable('2026-12-21 10:00:00+00:00');

        $batch->recordUndo($undo, $at);

        self::assertSame($at, $batch->undoneAt());
        self::assertSame($undo, $batch->undoBatchId());
        self::assertFalse($batch->canBeUndone());
    }

    public function test_undo_batch_cannot_be_undone(): void
    {
        $batch = Batch::open(self::USER, BatchKind::Undo, null, null, new \DateTimeImmutable());
        self::assertFalse($batch->canBeUndone());

        try {
            $batch->recordUndo(BatchId::generate(), new \DateTimeImmutable());
            self::fail('BatchNotUndoable expected');
        } catch (BatchNotUndoable) {
        }

        self::assertNull($batch->undoneAt());
        self::assertNull($batch->undoBatchId());
    }

    public function test_import_batch_cannot_be_undone(): void
    {
        $batch = Batch::open(self::USER, BatchKind::Import, null, null, new \DateTimeImmutable());
        self::assertSame('import', $batch->kind()->value);
        self::assertFalse($batch->canBeUndone());

        try {
            $batch->recordUndo(BatchId::generate(), new \DateTimeImmutable());
            self::fail('BatchNotUndoable expected');
        } catch (BatchNotUndoable) {
        }

        self::assertNull($batch->undoneAt());
    }

    public function test_batch_cannot_be_undone_twice(): void
    {
        $batch = Batch::open(self::USER, BatchKind::Adjustment, null, null, new \DateTimeImmutable());
        $first = BatchId::generate();
        $firstAt = new \DateTimeImmutable('2026-12-21 10:00:00+00:00');
        $batch->recordUndo($first, $firstAt);

        try {
            $batch->recordUndo(BatchId::generate(), new \DateTimeImmutable('2026-12-22 10:00:00+00:00'));
            self::fail('BatchAlreadyUndone expected');
        } catch (BatchAlreadyUndone) {
        }

        self::assertSame($first, $batch->undoBatchId());
        self::assertSame($firstAt, $batch->undoneAt());
    }
}
