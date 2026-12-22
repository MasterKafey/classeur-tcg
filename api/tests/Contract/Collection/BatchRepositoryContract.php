<?php

declare(strict_types=1);

namespace App\Tests\Contract\Collection;

use App\Collection\Domain\Batch;
use App\Collection\Domain\BatchId;
use App\Collection\Domain\BatchKind;
use App\Collection\Domain\Exception\BatchNotFound;
use App\Collection\Domain\Language;
use App\Collection\Domain\Port\BatchRepository;

/**
 * Behaviour every BatchRepository implementation must honour (in-memory and Doctrine alike).
 */
trait BatchRepositoryContract
{
    private const BATCH_USER_A = '0199aaaa-bbbb-7ccc-8ddd-eeeeffff0001';
    private const BATCH_USER_B = '0199aaaa-bbbb-7ccc-8ddd-eeeeffff0002';
    private const BATCH_SET = '0199aaaa-bbbb-7ccc-8ddd-000000000001';
    private const BATCH_PRINTING_1 = '0199aaaa-bbbb-7ccc-8ddd-0000000000a1';
    private const BATCH_PRINTING_2 = '0199aaaa-bbbb-7ccc-8ddd-0000000000a2';
    private const REQUEST_1 = '0199aaaa-bbbb-7ccc-8ddd-0000000000f1';
    private const REQUEST_2 = '0199aaaa-bbbb-7ccc-8ddd-0000000000f2';

    abstract protected function batches(): BatchRepository;

    public function test_add_then_get_returns_the_batch_and_its_movements_in_order(): void
    {
        $repository = $this->batches();
        $batch = Batch::open(self::BATCH_USER_A, BatchKind::QuickEntry, self::BATCH_SET, self::REQUEST_1, new \DateTimeImmutable('2026-12-20 10:00:00+00:00'));
        $batch->record(self::BATCH_PRINTING_2, Language::French, 3, 3);
        $batch->record(self::BATCH_PRINTING_1, Language::English, -4, -1);
        $batch->record(self::BATCH_PRINTING_1, Language::German, -2, 0);
        $repository->add($batch);

        $loaded = $repository->get(self::BATCH_USER_A, $batch->id());

        self::assertTrue($loaded->id()->equals($batch->id()));
        self::assertSame(self::BATCH_USER_A, $loaded->userId());
        self::assertSame(BatchKind::QuickEntry, $loaded->kind());
        self::assertSame(self::BATCH_SET, $loaded->setId());
        self::assertSame(self::REQUEST_1, $loaded->clientRequestId());
        self::assertSame($batch->createdAt()->getTimestamp(), $loaded->createdAt()->getTimestamp());
        self::assertNull($loaded->undoneAt());
        self::assertNull($loaded->undoBatchId());
        self::assertCount(3, $loaded->movements());
        foreach ($batch->movements() as $index => $movement) {
            $stored = $loaded->movements()[$index];
            self::assertTrue($stored->id()->equals($movement->id()));
            self::assertTrue($stored->batchId()->equals($batch->id()));
            self::assertSame(self::BATCH_USER_A, $stored->userId());
            self::assertSame($movement->printingId(), $stored->printingId());
            self::assertSame($movement->language(), $stored->language());
            self::assertSame($movement->requestedDelta(), $stored->requestedDelta());
            self::assertSame($movement->appliedDelta(), $stored->appliedDelta());
            self::assertSame($movement->at()->getTimestamp(), $stored->at()->getTimestamp());
        }
    }

    public function test_a_batch_without_set_nor_client_request_is_stored(): void
    {
        $repository = $this->batches();
        $batch = Batch::open(self::BATCH_USER_A, BatchKind::Undo, null, null, new \DateTimeImmutable('2026-12-20 10:00:00+00:00'));
        $repository->add($batch);
        $repository->add(Batch::open(self::BATCH_USER_A, BatchKind::Undo, null, null, new \DateTimeImmutable('2026-12-20 10:00:00+00:00')));

        $loaded = $repository->get(self::BATCH_USER_A, $batch->id());

        self::assertSame(BatchKind::Undo, $loaded->kind());
        self::assertNull($loaded->setId());
        self::assertNull($loaded->clientRequestId());
        self::assertSame([], $loaded->movements());
    }

    public function test_get_throws_batch_not_found_for_an_unknown_batch_or_another_user(): void
    {
        $repository = $this->batches();
        $batch = Batch::open(self::BATCH_USER_A, BatchKind::Adjustment, null, null, new \DateTimeImmutable());
        $repository->add($batch);

        foreach ([[self::BATCH_USER_B, $batch->id()], [self::BATCH_USER_A, BatchId::generate()]] as [$userId, $batchId]) {
            try {
                $repository->get($userId, $batchId);
                self::fail('BatchNotFound expected');
            } catch (BatchNotFound) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function test_client_request_id_unique_per_user(): void
    {
        $repository = $this->batches();
        $mine = Batch::open(self::BATCH_USER_A, BatchKind::QuickEntry, self::BATCH_SET, self::REQUEST_1, new \DateTimeImmutable());
        $theirs = Batch::open(self::BATCH_USER_B, BatchKind::QuickEntry, self::BATCH_SET, self::REQUEST_1, new \DateTimeImmutable());
        $repository->add($mine);
        $repository->add($theirs);

        self::assertTrue($repository->byClientRequestId(self::BATCH_USER_A, self::REQUEST_1)?->id()->equals($mine->id()));
        self::assertTrue($repository->byClientRequestId(self::BATCH_USER_B, strtoupper(self::REQUEST_1))?->id()->equals($theirs->id()));
        self::assertNull($repository->byClientRequestId(self::BATCH_USER_A, self::REQUEST_2));

        $this->expectException(\LogicException::class);

        $repository->add(Batch::open(self::BATCH_USER_A, BatchKind::Adjustment, null, self::REQUEST_1, new \DateTimeImmutable()));
    }

    public function test_recent_is_newest_first_and_limited(): void
    {
        $repository = $this->batches();
        $oldest = Batch::open(self::BATCH_USER_A, BatchKind::QuickEntry, self::BATCH_SET, null, new \DateTimeImmutable('2026-12-01 10:00:00+00:00'));
        $newest = Batch::open(self::BATCH_USER_A, BatchKind::Adjustment, null, null, new \DateTimeImmutable('2026-12-20 10:00:00+00:00'));
        $middle = Batch::open(self::BATCH_USER_A, BatchKind::Adjustment, null, null, new \DateTimeImmutable('2026-12-10 10:00:00+00:00'));
        // Same second as $middle but created later: the identifier breaks the tie.
        $middleLater = Batch::open(self::BATCH_USER_A, BatchKind::Adjustment, null, null, new \DateTimeImmutable('2026-12-10 10:00:00+00:00'));
        $middleLater->record(self::BATCH_PRINTING_1, Language::French, 1, 1);
        foreach ([$oldest, $newest, $middleLater, $middle] as $batch) {
            $repository->add($batch);
        }
        $repository->add(Batch::open(self::BATCH_USER_B, BatchKind::Adjustment, null, null, new \DateTimeImmutable('2026-12-30 10:00:00+00:00')));

        self::assertSame($this->batchIds([$newest, $middleLater, $middle]), $this->batchIds($repository->recent(self::BATCH_USER_A, 3)));
        self::assertSame($this->batchIds([$newest, $middleLater, $middle, $oldest]), $this->batchIds($repository->recent(self::BATCH_USER_A, 50)));
        self::assertCount(1, $repository->recent(self::BATCH_USER_A, 2)[1]->movements());
        self::assertSame([], $repository->recent('0199aaaa-bbbb-7ccc-8ddd-eeeeffff0009', 20));
    }

    public function test_mark_undone_records_the_undo_batch_and_date(): void
    {
        $repository = $this->batches();
        $batch = Batch::open(self::BATCH_USER_A, BatchKind::QuickEntry, self::BATCH_SET, null, new \DateTimeImmutable('2026-12-20 10:00:00+00:00'));
        $repository->add($batch);
        $undo = Batch::open(self::BATCH_USER_A, BatchKind::Undo, null, null, new \DateTimeImmutable('2026-12-21 10:00:00+00:00'));
        $repository->add($undo);

        $repository->markUndone(strtoupper(self::BATCH_USER_A), $batch->id(), $undo->id(), $undo->createdAt());

        $loaded = $repository->get(self::BATCH_USER_A, $batch->id());
        self::assertTrue($loaded->undoBatchId()?->equals($undo->id()));
        self::assertSame($undo->createdAt()->getTimestamp(), $loaded->undoneAt()?->getTimestamp());
        self::assertFalse($loaded->canBeUndone());
        self::assertNull($repository->get(self::BATCH_USER_A, $undo->id())->undoneAt());
    }

    public function test_mark_undone_fails_for_a_batch_already_undone_unknown_or_of_another_user(): void
    {
        $repository = $this->batches();
        $batch = Batch::open(self::BATCH_USER_A, BatchKind::QuickEntry, self::BATCH_SET, null, new \DateTimeImmutable('2026-12-20 10:00:00+00:00'));
        $repository->add($batch);
        $first = BatchId::generate();
        $repository->markUndone(self::BATCH_USER_A, $batch->id(), $first, new \DateTimeImmutable('2026-12-21 10:00:00+00:00'));

        foreach ([
            [self::BATCH_USER_A, $batch->id()],
            [self::BATCH_USER_B, $batch->id()],
            [self::BATCH_USER_A, BatchId::generate()],
        ] as [$userId, $batchId]) {
            try {
                $repository->markUndone($userId, $batchId, BatchId::generate(), new \DateTimeImmutable('2026-12-22 10:00:00+00:00'));
                self::fail('LogicException expected');
            } catch (\LogicException) {
                self::addToAssertionCount(1);
            }
        }

        $loaded = $repository->get(self::BATCH_USER_A, $batch->id());
        self::assertTrue($loaded->undoBatchId()?->equals($first), 'the first undo is kept');
        self::assertSame('2026-12-21', $loaded->undoneAt()?->format('Y-m-d'));
    }

    public function test_all_of_lists_the_users_batches_oldest_first(): void
    {
        $repository = $this->batches();
        $newest = Batch::open(self::BATCH_USER_A, BatchKind::Adjustment, null, null, new \DateTimeImmutable('2026-12-20 10:00:00+00:00'));
        $oldest = Batch::open(self::BATCH_USER_A, BatchKind::QuickEntry, self::BATCH_SET, null, new \DateTimeImmutable('2026-12-01 10:00:00+00:00'));
        $oldest->record(self::BATCH_PRINTING_1, Language::French, 2, 2);
        $middle = Batch::open(self::BATCH_USER_A, BatchKind::Adjustment, null, null, new \DateTimeImmutable('2026-12-10 10:00:00+00:00'));
        // Same second as $middle but created later: the identifier breaks the tie.
        $middleLater = Batch::open(self::BATCH_USER_A, BatchKind::Adjustment, null, null, new \DateTimeImmutable('2026-12-10 10:00:00+00:00'));
        foreach ([$newest, $middleLater, $oldest, $middle] as $batch) {
            $repository->add($batch);
        }
        $repository->add(Batch::open(self::BATCH_USER_B, BatchKind::Adjustment, null, null, new \DateTimeImmutable('2026-11-30 10:00:00+00:00')));

        $all = $repository->allOf(strtoupper(self::BATCH_USER_A));

        self::assertSame($this->batchIds([$oldest, $middle, $middleLater, $newest]), $this->batchIds($all));
        self::assertCount(1, $all[0]->movements());
        self::assertSame([], $repository->allOf('0199aaaa-bbbb-7ccc-8ddd-eeeeffff0009'));
    }

    public function test_imported_quantities_sums_the_users_import_movements_per_printing_and_language(): void
    {
        $repository = $this->batches();
        $import = Batch::open(self::BATCH_USER_A, BatchKind::Import, null, null, new \DateTimeImmutable('2026-12-20 10:00:00+00:00'));
        $import->record(self::BATCH_PRINTING_1, Language::French, 3, 3);
        $import->record(self::BATCH_PRINTING_2, Language::English, 1, 1);
        $repository->add($import);
        $second = Batch::open(self::BATCH_USER_A, BatchKind::Import, null, null, new \DateTimeImmutable('2026-12-21 10:00:00+00:00'));
        $second->record(self::BATCH_PRINTING_1, Language::French, 2, 2);
        $repository->add($second);
        $quickEntry = Batch::open(self::BATCH_USER_A, BatchKind::QuickEntry, self::BATCH_SET, null, new \DateTimeImmutable('2026-12-20 10:00:00+00:00'));
        $quickEntry->record(self::BATCH_PRINTING_2, Language::French, 1, 1);
        $repository->add($quickEntry);
        $theirs = Batch::open(self::BATCH_USER_B, BatchKind::Import, null, null, new \DateTimeImmutable('2026-12-20 10:00:00+00:00'));
        $theirs->record(self::BATCH_PRINTING_2, Language::German, 1, 1);
        $repository->add($theirs);

        $quantities = $repository->importedQuantities(strtoupper(self::BATCH_USER_A));
        ksort($quantities);

        self::assertSame([self::BATCH_PRINTING_1.'|fr' => 5, self::BATCH_PRINTING_2.'|en' => 1], $quantities);
        self::assertSame([], $repository->importedQuantities('0199aaaa-bbbb-7ccc-8ddd-eeeeffff0009'));
    }

    public function test_delete_all_of_user_keeps_other_users(): void
    {
        $repository = $this->batches();
        $mine = Batch::open(self::BATCH_USER_A, BatchKind::QuickEntry, self::BATCH_SET, self::REQUEST_1, new \DateTimeImmutable());
        $mine->record(self::BATCH_PRINTING_1, Language::French, 2, 2);
        $theirs = Batch::open(self::BATCH_USER_B, BatchKind::QuickEntry, self::BATCH_SET, self::REQUEST_1, new \DateTimeImmutable());
        $theirs->record(self::BATCH_PRINTING_1, Language::French, 1, 1);
        $repository->add($mine);
        $repository->add($theirs);

        $repository->deleteAllOf(self::BATCH_USER_A);
        $repository->deleteAllOf(self::BATCH_USER_A);

        self::assertSame([], $repository->recent(self::BATCH_USER_A, 50));
        self::assertNull($repository->byClientRequestId(self::BATCH_USER_A, self::REQUEST_1));
        self::assertCount(1, $repository->get(self::BATCH_USER_B, $theirs->id())->movements());
        // The client request identifier is free again for the deleted user.
        $repository->add(Batch::open(self::BATCH_USER_A, BatchKind::QuickEntry, self::BATCH_SET, self::REQUEST_1, new \DateTimeImmutable()));
        self::assertNotNull($repository->byClientRequestId(self::BATCH_USER_A, self::REQUEST_1));
    }

    /**
     * @param list<Batch> $batches
     *
     * @return list<string>
     */
    private function batchIds(array $batches): array
    {
        return array_map(static fn (Batch $batch): string => $batch->id()->toString(), $batches);
    }
}
