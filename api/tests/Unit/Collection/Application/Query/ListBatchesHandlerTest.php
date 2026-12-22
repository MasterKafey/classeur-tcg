<?php

declare(strict_types=1);

namespace App\Tests\Unit\Collection\Application\Query;

use App\Catalog\Application\Query\GetPrintings;
use App\Catalog\Application\Query\GetSetSummaries;
use App\Catalog\Application\Query\SetSummary;
use App\Collection\Application\Query\BatchView;
use App\Collection\Application\Query\BatchViews;
use App\Collection\Application\Query\GetBatch;
use App\Collection\Application\Query\GetBatchHandler;
use App\Collection\Application\Query\ListBatches;
use App\Collection\Application\Query\ListBatchesHandler;
use App\Collection\Domain\Batch;
use App\Collection\Domain\BatchId;
use App\Collection\Domain\BatchKind;
use App\Collection\Domain\Exception\BatchNotFound;
use App\Collection\Domain\Language;
use App\Tests\Collection\CollectionCatalogFixture as Catalog;
use App\Tests\Collection\InMemory\InMemoryBatchRepository;
use App\Tests\Collection\StubCatalogQueryBus;
use PHPUnit\Framework\TestCase;

final class ListBatchesHandlerTest extends TestCase
{
    private const ALICE = '0190a000-0000-7000-8000-000000000001';
    private const BOB = '0190a000-0000-7000-8000-000000000002';

    private InMemoryBatchRepository $batches;
    private StubCatalogQueryBus $catalog;
    private ListBatchesHandler $list;
    private GetBatchHandler $get;

    protected function setUp(): void
    {
        $this->batches = new InMemoryBatchRepository();
        $this->catalog = Catalog::catalog();
        $this->catalog->addSummary(new SetSummary(Catalog::SET, 'yugioh', 'MAMO', 'Mystic Armory', null, 3, 'ready'));
        $this->catalog->addSummary(new SetSummary(Catalog::OTHER_SET, 'yugioh', 'AAAA', 'Another', null, 1, 'ready'));
        $views = new BatchViews($this->catalog);
        $this->list = new ListBatchesHandler($this->batches, $views);
        $this->get = new GetBatchHandler($this->batches, $views);
    }

    public function test_batches_are_listed_newest_first_with_their_movements_described(): void
    {
        $quickEntry = $this->batch(self::ALICE, BatchKind::QuickEntry, Catalog::SET, '10:00');
        $quickEntry->record(Catalog::P1_C, Language::French, 2, 2);
        $quickEntry->record(Catalog::P1_SR, Language::English, 1, 1);
        $removal = $this->batch(self::ALICE, BatchKind::Adjustment, Catalog::OTHER_SET, '10:05');
        $removal->record(Catalog::OTHER_P1_UR, Language::German, -3, -1);
        $bobs = $this->batch(self::BOB, BatchKind::Adjustment, Catalog::SET, '10:10');
        $bobs->record(Catalog::P1_C, Language::French, 1, 1);
        foreach ([$quickEntry, $removal, $bobs] as $batch) {
            $this->batches->add($batch);
        }

        $views = ($this->list)(new ListBatches(self::ALICE, 20));

        self::assertCount(2, $views);
        self::assertEquals(new BatchView(
            $removal->id()->toString(),
            'adjustment',
            '2026-12-20T10:05:00+00:00',
            null,
            ['id' => Catalog::OTHER_SET, 'code' => 'AAAA', 'name' => 'Another'],
            -1,
            [[
                'printingId' => Catalog::OTHER_P1_UR,
                'number' => '001',
                'rarityShortLabel' => 'UR',
                'rarityCode' => 'UR',
                'finish' => 'foil',
                'language' => 'de',
                'requestedDelta' => -3,
                'appliedDelta' => -1,
            ]],
        ), $views[0]);
        self::assertSame($quickEntry->id()->toString(), $views[1]->id);
        self::assertSame('quick_entry', $views[1]->kind);
        self::assertSame(3, $views[1]->totalApplied);
        self::assertSame(
            [[Catalog::P1_C, '001', 'C', 'normal', 'fr', 2, 2], [Catalog::P1_SR, '001', 'SR', 'foil', 'en', 1, 1]],
            array_map(static fn (array $m): array => [$m['printingId'], $m['number'], $m['rarityCode'], $m['finish'], $m['language'], $m['requestedDelta'], $m['appliedDelta']], $views[1]->movements),
        );
    }

    public function test_catalog_is_asked_once_per_list_with_each_printing_and_set_once(): void
    {
        foreach (['10:00', '10:01'] as $time) {
            $batch = $this->batch(self::ALICE, BatchKind::QuickEntry, Catalog::SET, $time);
            $batch->record(Catalog::P1_C, Language::French, 1, 1);
            $batch->record(Catalog::P1_C, Language::English, 1, 1);
            $this->batches->add($batch);
        }

        ($this->list)(new ListBatches(self::ALICE, 20));

        self::assertEquals([new GetPrintings([Catalog::P1_C]), new GetSetSummaries([Catalog::SET])], $this->catalog->asked);
    }

    public function test_limit_keeps_the_newest_batches(): void
    {
        foreach (['10:00', '10:01', '10:02'] as $time) {
            $this->batches->add($this->batch(self::ALICE, BatchKind::Adjustment, Catalog::SET, $time));
        }

        $views = ($this->list)(new ListBatches(self::ALICE, 2));

        self::assertSame(['2026-12-20T10:02:00+00:00', '2026-12-20T10:01:00+00:00'], array_map(static fn (BatchView $v): string => $v->createdAt, $views));
    }

    public function test_no_batch_asks_nothing(): void
    {
        self::assertSame([], ($this->list)(new ListBatches(self::ALICE, 20)));
        self::assertSame([], $this->catalog->asked);
    }

    public function test_an_undone_batch_shows_when_and_a_batch_without_set_has_none(): void
    {
        $batch = $this->batch(self::ALICE, BatchKind::QuickEntry, null, '10:00');
        $this->batches->add($batch);
        $this->batches->markUndone(self::ALICE, $batch->id(), BatchId::generate(), new \DateTimeImmutable('2026-12-20 11:00:00+00:00'));

        $view = ($this->get)(new GetBatch(self::ALICE, $batch->id()));

        self::assertSame('2026-12-20T11:00:00+00:00', $view->undoneAt);
        self::assertNull($view->set);
        self::assertSame(0, $view->totalApplied);
        self::assertSame([], $view->movements);
    }

    public function test_get_batch_of_another_user_is_not_found(): void
    {
        $bobs = $this->batch(self::BOB, BatchKind::Adjustment, Catalog::SET, '10:00');
        $this->batches->add($bobs);

        $this->expectException(BatchNotFound::class);

        ($this->get)(new GetBatch(self::ALICE, $bobs->id()));
    }

    public function test_a_printing_catalog_does_not_describe_is_a_logic_error(): void
    {
        $batch = $this->batch(self::ALICE, BatchKind::Adjustment, Catalog::SET, '10:00');
        $batch->record('0190d000-0000-7000-8000-000000000099', Language::French, 1, 1);
        $this->batches->add($batch);

        $this->expectException(\LogicException::class);

        ($this->list)(new ListBatches(self::ALICE, 20));
    }

    public function test_a_set_catalog_does_not_describe_is_a_logic_error(): void
    {
        $this->batches->add($this->batch(self::ALICE, BatchKind::Adjustment, '0190b000-0000-7000-8000-000000000099', '10:00'));

        $this->expectException(\LogicException::class);

        ($this->list)(new ListBatches(self::ALICE, 20));
    }

    private function batch(string $userId, BatchKind $kind, ?string $setId, string $time): Batch
    {
        return Batch::open($userId, $kind, $setId, null, new \DateTimeImmutable('2026-12-20 '.$time.':00+00:00'));
    }
}
