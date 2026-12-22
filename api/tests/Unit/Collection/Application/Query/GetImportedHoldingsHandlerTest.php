<?php

declare(strict_types=1);

namespace App\Tests\Unit\Collection\Application\Query;

use App\Collection\Application\Query\GetImportedHoldings;
use App\Collection\Application\Query\GetImportedHoldingsHandler;
use App\Collection\Application\Query\HoldingView;
use App\Collection\Domain\Batch;
use App\Collection\Domain\BatchKind;
use App\Collection\Domain\Language;
use App\Tests\Collection\InMemory\InMemoryBatchRepository;
use PHPUnit\Framework\TestCase;

final class GetImportedHoldingsHandlerTest extends TestCase
{
    private const ALICE = '0190a000-0000-7000-8000-000000000001';
    private const BOB = '0190a000-0000-7000-8000-000000000002';
    private const P1 = '0190a000-0000-7000-8000-0000000000a1';
    private const P2 = '0190a000-0000-7000-8000-0000000000a2';

    public function test_it_sums_the_copies_of_every_import_batch_of_the_user_only(): void
    {
        $batches = new InMemoryBatchRepository();
        $first = Batch::open(self::ALICE, BatchKind::Import, null, null, new \DateTimeImmutable('2026-12-20 10:00:00+00:00'));
        $first->record(self::P2, Language::French, 3, 3);
        $first->record(self::P1, Language::French, 1, 1);
        $batches->add($first);
        $second = Batch::open(self::ALICE, BatchKind::Import, null, null, new \DateTimeImmutable('2026-12-21 10:00:00+00:00'));
        $second->record(self::P1, Language::English, 2, 2);
        $second->record(self::P2, Language::French, 1, 1);
        $batches->add($second);
        $manual = Batch::open(self::ALICE, BatchKind::Adjustment, null, null, new \DateTimeImmutable('2026-12-21 10:00:00+00:00'));
        $manual->record(self::P1, Language::French, 5, 5);
        $batches->add($manual);
        $theirs = Batch::open(self::BOB, BatchKind::Import, null, null, new \DateTimeImmutable('2026-12-21 10:00:00+00:00'));
        $theirs->record(self::P1, Language::French, 9, 9);
        $batches->add($theirs);

        $views = (new GetImportedHoldingsHandler($batches))(new GetImportedHoldings(strtoupper(self::ALICE)));

        self::assertEquals([
            new HoldingView(self::P1, 'en', 2),
            new HoldingView(self::P1, 'fr', 1),
            new HoldingView(self::P2, 'fr', 4),
        ], $views);
    }

    public function test_a_user_without_import_has_none(): void
    {
        self::assertSame([], (new GetImportedHoldingsHandler(new InMemoryBatchRepository()))(new GetImportedHoldings(self::ALICE)));
    }
}
