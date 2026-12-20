<?php

declare(strict_types=1);

namespace App\Tests\Unit\Collection\Application;

use App\Collection\Application\Command\ImportHoldings;
use App\Collection\Application\Command\ImportHoldingsHandler;
use App\Collection\Application\Command\UndoBatch;
use App\Collection\Application\Command\UndoBatchHandler;
use App\Collection\Domain\Batch;
use App\Collection\Domain\BatchKind;
use App\Collection\Domain\Exception\BatchNotUndoable;
use App\Collection\Domain\Exception\InvalidDelta;
use App\Collection\Domain\Exception\InvalidLanguage;
use App\Collection\Domain\Exception\PrintingNotFound;
use App\Collection\Domain\Exception\QuantityLimitReached;
use App\Collection\Domain\Holding;
use App\Collection\Domain\Language;
use App\Collection\Domain\Movement;
use App\Tests\Collection\CollectionCatalogFixture as Catalog;
use App\Tests\Collection\InMemory\InMemoryBatchRepository;
use App\Tests\Collection\InMemory\InMemoryHoldingRepository;
use App\Tests\Shared\FrozenClock;
use App\Tests\Shared\ImmediateTransactionalSession;
use PHPUnit\Framework\TestCase;

final class ImportHoldingsHandlerTest extends TestCase
{
    private const ALICE = '0190a000-0000-7000-8000-000000000001';
    private const BOB = '0190a000-0000-7000-8000-000000000002';

    private InMemoryHoldingRepository $holdings;
    private InMemoryBatchRepository $batches;
    private ImmediateTransactionalSession $transaction;
    private FrozenClock $clock;
    private ImportHoldingsHandler $import;

    protected function setUp(): void
    {
        $this->holdings = new InMemoryHoldingRepository();
        $this->batches = new InMemoryBatchRepository();
        $this->transaction = new ImmediateTransactionalSession();
        $this->clock = new FrozenClock('2026-12-20 10:00:00');
        $this->import = new ImportHoldingsHandler($this->holdings, $this->batches, Catalog::catalog(), $this->transaction, $this->clock);
    }

    public function test_lines_are_added_to_existing_quantities_in_one_import_batch(): void
    {
        $this->seed(self::ALICE, Catalog::P1_C, Language::French, 5);

        $result = ($this->import)(new ImportHoldings(strtoupper(self::ALICE), [
            ['printingId' => strtoupper(Catalog::P1_C), 'language' => 'fr', 'quantity' => 3],
            ['printingId' => Catalog::OTHER_P1_UR, 'language' => 'fr', 'quantity' => 2],
        ]));

        self::assertSame(2, $result->imported);
        self::assertSame(0, $result->skippedAlreadyImported);
        self::assertSame(8, $this->quantity(self::ALICE, Catalog::P1_C, Language::French));
        self::assertSame(2, $this->quantity(self::ALICE, Catalog::OTHER_P1_UR, Language::French));
        $created = $this->holding(self::ALICE, Catalog::OTHER_P1_UR, Language::French);
        self::assertSame(Catalog::OTHER_CARD, $created->cardId());
        self::assertSame(Catalog::OTHER_SET, $created->setId());

        $batches = $this->batches->allOf(self::ALICE);
        self::assertCount(1, $batches);
        $batch = $batches[0];
        self::assertSame(BatchKind::Import, $batch->kind());
        self::assertNull($batch->setId());
        self::assertNull($batch->clientRequestId());
        self::assertSame('2026-12-20T10:00:00+00:00', $batch->createdAt()->format(\DATE_ATOM));
        self::assertSame([Catalog::P1_C.'|fr|3|3', Catalog::OTHER_P1_UR.'|fr|2|2'], $this->movementsOf($batch));
        self::assertSame(['collection.holdings.'.self::ALICE], $this->transaction->locks);
    }

    public function test_replaying_the_import_skips_every_line_and_changes_nothing(): void
    {
        $lines = [
            ['printingId' => Catalog::P1_C, 'language' => 'fr', 'quantity' => 3],
            ['printingId' => Catalog::P2_C, 'language' => 'fr', 'quantity' => 1],
        ];
        ($this->import)(new ImportHoldings(self::ALICE, $lines));

        $again = ($this->import)(new ImportHoldings(self::ALICE, $lines));

        self::assertSame(0, $again->imported);
        self::assertSame(2, $again->skippedAlreadyImported);
        self::assertCount(1, $this->batches->allOf(self::ALICE));
        self::assertSame(3, $this->quantity(self::ALICE, Catalog::P1_C, Language::French));
        self::assertSame(1, $this->quantity(self::ALICE, Catalog::P2_C, Language::French));
    }

    public function test_only_the_lines_not_imported_yet_are_added(): void
    {
        ($this->import)(new ImportHoldings(self::ALICE, [['printingId' => Catalog::P1_C, 'language' => 'fr', 'quantity' => 3]]));
        // A copy recorded by hand afterwards is not an import: it does not stop the line from being imported.
        $this->seed(self::ALICE, Catalog::P2_C, Language::French, 1);

        $result = ($this->import)(new ImportHoldings(self::ALICE, [
            ['printingId' => Catalog::P1_C, 'language' => 'fr', 'quantity' => 3],
            ['printingId' => Catalog::P1_C, 'language' => 'en', 'quantity' => 1],
            ['printingId' => Catalog::P2_C, 'language' => 'fr', 'quantity' => 2],
        ]));

        self::assertSame([2, 1], [$result->imported, $result->skippedAlreadyImported]);
        self::assertSame(3, $this->quantity(self::ALICE, Catalog::P1_C, Language::French));
        self::assertSame(1, $this->quantity(self::ALICE, Catalog::P1_C, Language::English));
        self::assertSame(3, $this->quantity(self::ALICE, Catalog::P2_C, Language::French));
        self::assertCount(2, $this->batches->allOf(self::ALICE));
    }

    public function test_an_import_of_another_user_does_not_skip_lines(): void
    {
        $lines = [['printingId' => Catalog::P1_C, 'language' => 'fr', 'quantity' => 3]];
        ($this->import)(new ImportHoldings(self::BOB, $lines));

        $result = ($this->import)(new ImportHoldings(self::ALICE, $lines));

        self::assertSame([1, 0], [$result->imported, $result->skippedAlreadyImported]);
        self::assertSame(3, $this->quantity(self::ALICE, Catalog::P1_C, Language::French));
    }

    public function test_an_empty_list_creates_no_batch(): void
    {
        $result = ($this->import)(new ImportHoldings(self::ALICE, []));

        self::assertSame([0, 0], [$result->imported, $result->skippedAlreadyImported]);
        self::assertSame([], $this->batches->allOf(self::ALICE));
    }

    public function test_an_invalid_line_applies_nothing(): void
    {
        foreach ([
            [['printingId' => Catalog::P1_C, 'language' => 'fr', 'quantity' => 0], InvalidDelta::class],
            [['printingId' => Catalog::P1_C, 'language' => 'fr', 'quantity' => -1], InvalidDelta::class],
            [['printingId' => Catalog::P1_C, 'language' => 'xx', 'quantity' => 1], InvalidLanguage::class],
            [['printingId' => '0190d000-0000-7000-8000-0000000000ff', 'language' => 'fr', 'quantity' => 1], PrintingNotFound::class],
        ] as [$invalid, $expected]) {
            try {
                ($this->import)(new ImportHoldings(self::ALICE, [['printingId' => Catalog::P2_C, 'language' => 'fr', 'quantity' => 1], $invalid]));
                self::fail($expected.' expected');
            } catch (InvalidDelta|InvalidLanguage|PrintingNotFound $exception) {
                self::assertSame($expected, $exception::class);
            }
        }

        self::assertSame(0, $this->quantity(self::ALICE, Catalog::P2_C, Language::French));
        self::assertSame([], $this->batches->allOf(self::ALICE));
    }

    public function test_a_quantity_beyond_the_cap_applies_nothing(): void
    {
        $this->seed(self::ALICE, Catalog::P1_C, Language::French, 99_998);

        try {
            ($this->import)(new ImportHoldings(self::ALICE, [
                ['printingId' => Catalog::P2_C, 'language' => 'fr', 'quantity' => 1],
                ['printingId' => Catalog::P1_C, 'language' => 'fr', 'quantity' => 2],
            ]));
            self::fail('QuantityLimitReached expected');
        } catch (QuantityLimitReached) {
        }

        self::assertSame(99_998, $this->quantity(self::ALICE, Catalog::P1_C, Language::French));
        self::assertSame(0, $this->quantity(self::ALICE, Catalog::P2_C, Language::French));
        self::assertSame([], $this->batches->allOf(self::ALICE));
    }

    public function test_an_import_batch_cannot_be_undone(): void
    {
        ($this->import)(new ImportHoldings(self::ALICE, [['printingId' => Catalog::P1_C, 'language' => 'fr', 'quantity' => 3]]));
        $batch = $this->batches->allOf(self::ALICE)[0];
        $undo = new UndoBatchHandler($this->holdings, $this->batches, $this->transaction, $this->clock);

        try {
            $undo(new UndoBatch(self::ALICE, $batch->id()));
            self::fail('BatchNotUndoable expected');
        } catch (BatchNotUndoable) {
        }

        self::assertSame(3, $this->quantity(self::ALICE, Catalog::P1_C, Language::French));
        self::assertCount(1, $this->batches->allOf(self::ALICE));
        self::assertNull($this->batches->get(self::ALICE, $batch->id())->undoneAt());
    }

    private function seed(string $userId, string $printingId, Language $language, int $quantity): void
    {
        $holding = Holding::open($userId, $printingId, $language, Catalog::CARD_1, Catalog::SET, new \DateTimeImmutable('2026-01-01'));
        $holding->apply($quantity, new \DateTimeImmutable('2026-01-01'));
        $this->holdings->save($holding);
    }

    private function holding(string $userId, string $printingId, Language $language): Holding
    {
        $holding = $this->holdings->forUpdate($userId, [[$printingId, $language]])[Holding::keyOf($printingId, $language)] ?? null;
        self::assertNotNull($holding);

        return $holding;
    }

    private function quantity(string $userId, string $printingId, Language $language): int
    {
        $holding = $this->holdings->forUpdate($userId, [[$printingId, $language]])[Holding::keyOf($printingId, $language)] ?? null;

        return $holding?->quantity() ?? 0;
    }

    /**
     * @return list<string> printing|language|requested|applied
     */
    private function movementsOf(Batch $batch): array
    {
        return array_map(
            static fn (Movement $movement): string => \sprintf('%s|%s|%d|%d', $movement->printingId(), $movement->language()->value, $movement->requestedDelta(), $movement->appliedDelta()),
            $batch->movements(),
        );
    }
}
