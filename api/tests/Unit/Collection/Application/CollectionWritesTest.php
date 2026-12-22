<?php

declare(strict_types=1);

namespace App\Tests\Unit\Collection\Application;

use App\Catalog\Application\Query\QuickEntryResult;
use App\Catalog\Domain\Exception\SetNotFound;
use App\Collection\Application\Command\AdjustHolding;
use App\Collection\Application\Command\AdjustHoldingHandler;
use App\Collection\Application\Command\RecordQuickEntry;
use App\Collection\Application\Command\RecordQuickEntryHandler;
use App\Collection\Application\Command\UndoBatch;
use App\Collection\Application\Command\UndoBatchHandler;
use App\Collection\Application\EventHandler\OnUserDeletedRemoveCollection;
use App\Collection\Application\Exception\QuickEntryInvalid;
use App\Collection\Domain\Batch;
use App\Collection\Domain\BatchId;
use App\Collection\Domain\BatchKind;
use App\Collection\Domain\Exception\BatchAlreadyUndone;
use App\Collection\Domain\Exception\BatchNotFound;
use App\Collection\Domain\Exception\BatchNotUndoable;
use App\Collection\Domain\Exception\InvalidDelta;
use App\Collection\Domain\Exception\InvalidLanguage;
use App\Collection\Domain\Exception\NothingToRemove;
use App\Collection\Domain\Exception\PrintingNotFound;
use App\Collection\Domain\Exception\QuantityLimitReached;
use App\Collection\Domain\Exception\RequestIdConflict;
use App\Collection\Domain\Holding;
use App\Collection\Domain\Language;
use App\Collection\Domain\Movement;
use App\Identity\Domain\Event\UserDeleted;
use App\Identity\Domain\UserId;
use App\Tests\Collection\CollectionCatalogFixture as Catalog;
use App\Tests\Collection\InMemory\InMemoryBatchRepository;
use App\Tests\Collection\InMemory\InMemoryHoldingRepository;
use App\Tests\Collection\StubCatalogQueryBus;
use App\Tests\Shared\FrozenClock;
use App\Tests\Shared\ImmediateTransactionalSession;
use PHPUnit\Framework\TestCase;

final class CollectionWritesTest extends TestCase
{
    private const ALICE = '0190a000-0000-7000-8000-000000000001';
    private const BOB = '0190a000-0000-7000-8000-000000000002';
    private const REQUEST_1 = '0190e000-0000-7000-8000-000000000001';
    private const REQUEST_2 = '0190e000-0000-7000-8000-000000000002';
    private const REQUEST_3 = '0190e000-0000-7000-8000-000000000003';

    private InMemoryHoldingRepository $holdings;
    private InMemoryBatchRepository $batches;
    private StubCatalogQueryBus $catalog;
    private ImmediateTransactionalSession $transaction;
    private FrozenClock $clock;
    private RecordQuickEntryHandler $quickEntry;
    private AdjustHoldingHandler $adjust;
    private UndoBatchHandler $undo;

    protected function setUp(): void
    {
        $this->holdings = new InMemoryHoldingRepository();
        $this->batches = new InMemoryBatchRepository();
        $this->catalog = Catalog::catalog();
        $this->transaction = new ImmediateTransactionalSession();
        $this->clock = new FrozenClock('2026-12-20 10:00:00');
        $this->quickEntry = new RecordQuickEntryHandler($this->holdings, $this->batches, $this->catalog, $this->transaction, $this->clock);
        $this->adjust = new AdjustHoldingHandler($this->holdings, $this->batches, $this->catalog, $this->transaction, $this->clock);
        $this->undo = new UndoBatchHandler($this->holdings, $this->batches, $this->transaction, $this->clock);
    }

    public function test_quick_entry_adds_each_line_as_movement_in_one_batch(): void
    {
        $this->catalog->willParse(Catalog::SET, '001*2+1sr+002+001', new QuickEntryResult([
            Catalog::line(Catalog::P1_C, Catalog::CARD_1, '001', 'C', 2),
            Catalog::line(Catalog::P1_SR, Catalog::CARD_1, '001', 'SR', 1),
            Catalog::line(Catalog::P2_C, Catalog::CARD_2, '002', 'C', 1),
            Catalog::line(Catalog::P1_C, Catalog::CARD_1, '001', 'C', 1),
        ], []));

        $batchId = ($this->quickEntry)(new RecordQuickEntry(self::ALICE, strtoupper(Catalog::SET), 'fr', '001*2+1sr+002+001', strtoupper(self::REQUEST_1)))->batchId;

        $batch = $this->batches->get(self::ALICE, $batchId);
        self::assertSame(BatchKind::QuickEntry, $batch->kind());
        self::assertSame(Catalog::SET, $batch->setId());
        self::assertSame(self::REQUEST_1, $batch->clientRequestId());
        self::assertSame('2026-12-20T10:00:00+00:00', $batch->createdAt()->format(\DATE_ATOM));
        self::assertSame(
            [Catalog::P1_C.'|fr|2|2', Catalog::P1_SR.'|fr|1|1', Catalog::P2_C.'|fr|1|1', Catalog::P1_C.'|fr|1|1'],
            $this->movementsOf($batch),
        );
        self::assertSame(3, $this->quantity(self::ALICE, Catalog::P1_C, Language::French));
        self::assertSame(1, $this->quantity(self::ALICE, Catalog::P1_SR, Language::French));
        self::assertSame(1, $this->quantity(self::ALICE, Catalog::P2_C, Language::French));
        self::assertSame(0, $this->quantity(self::ALICE, Catalog::P1_C, Language::English));

        $holding = $this->holding(self::ALICE, Catalog::P2_C, Language::French);
        self::assertSame(Catalog::CARD_2, $holding->cardId());
        self::assertSame(Catalog::SET, $holding->setId());
        self::assertSame('2026-12-20T10:00:00+00:00', $holding->updatedAt()->format(\DATE_ATOM));
        self::assertCount(1, $this->batches->recent(self::ALICE, 50));
    }

    public function test_quick_entry_adds_to_an_existing_holding(): void
    {
        $this->seed(self::ALICE, Catalog::P1_C, Language::English, 4);
        $this->catalog->willParse(Catalog::SET, '001', new QuickEntryResult([Catalog::line(Catalog::P1_C, Catalog::CARD_1, '001', 'C', 1)], []));

        ($this->quickEntry)(new RecordQuickEntry(self::ALICE, Catalog::SET, 'en', '001', self::REQUEST_1));

        self::assertSame(5, $this->quantity(self::ALICE, Catalog::P1_C, Language::English));
        self::assertCount(1, $this->holdings->ofSet(self::ALICE, Catalog::SET));
    }

    public function test_quick_entry_with_one_rejected_token_applies_nothing_and_throws_quick_entry_invalid(): void
    {
        $this->catalog->willParse(Catalog::SET, '001+999', new QuickEntryResult(
            [Catalog::line(Catalog::P1_C, Catalog::CARD_1, '001', 'C', 1)],
            [['token' => '999', 'reason' => 'unknown_number']],
        ));

        try {
            ($this->quickEntry)(new RecordQuickEntry(self::ALICE, Catalog::SET, 'fr', '001+999', self::REQUEST_1));
            self::fail('QuickEntryInvalid expected');
        } catch (QuickEntryInvalid $exception) {
            self::assertSame([['token' => '999', 'reason' => 'unknown_number']], $exception->rejected);
            self::assertStringContainsString('not recognised', $exception->getMessage());
        }

        self::assertSame([], $this->batches->recent(self::ALICE, 50));
        self::assertSame([], $this->holdings->ofSet(self::ALICE, Catalog::SET));
        self::assertNull($this->batches->byClientRequestId(self::ALICE, self::REQUEST_1));
    }

    public function test_quick_entry_without_any_line_throws_quick_entry_invalid(): void
    {
        $this->catalog->willParse(Catalog::SET, ' + ', new QuickEntryResult([], []));

        try {
            ($this->quickEntry)(new RecordQuickEntry(self::ALICE, Catalog::SET, 'fr', ' + ', self::REQUEST_1));
            self::fail('QuickEntryInvalid expected');
        } catch (QuickEntryInvalid $exception) {
            self::assertSame([], $exception->rejected);
        }

        self::assertSame([], $this->batches->recent(self::ALICE, 50));
    }

    public function test_quick_entry_on_an_unknown_set_throws_set_not_found(): void
    {
        $this->expectException(SetNotFound::class);

        ($this->quickEntry)(new RecordQuickEntry(self::ALICE, '0190b000-0000-7000-8000-000000000099', 'fr', '001', self::REQUEST_1));
    }

    public function test_quick_entry_with_an_invalid_language_throws_invalid_language(): void
    {
        $this->catalog->willParse(Catalog::SET, '001', new QuickEntryResult([Catalog::line(Catalog::P1_C, Catalog::CARD_1, '001', 'C', 1)], []));

        try {
            ($this->quickEntry)(new RecordQuickEntry(self::ALICE, Catalog::SET, 'jp', '001', self::REQUEST_1));
            self::fail('InvalidLanguage expected');
        } catch (InvalidLanguage) {
        }

        self::assertSame([], $this->batches->recent(self::ALICE, 50));
    }

    public function test_quick_entry_beyond_the_quantity_cap_applies_nothing(): void
    {
        $this->seed(self::ALICE, Catalog::P2_C, Language::French, 99_998);
        $this->catalog->willParse(Catalog::SET, '001+002*2', new QuickEntryResult([
            Catalog::line(Catalog::P1_C, Catalog::CARD_1, '001', 'C', 1),
            Catalog::line(Catalog::P2_C, Catalog::CARD_2, '002', 'C', 2),
        ], []));

        try {
            ($this->quickEntry)(new RecordQuickEntry(self::ALICE, Catalog::SET, 'fr', '001+002*2', self::REQUEST_1));
            self::fail('QuantityLimitReached expected');
        } catch (QuantityLimitReached) {
        }

        self::assertSame(0, $this->quantity(self::ALICE, Catalog::P1_C, Language::French));
        self::assertSame(99_998, $this->quantity(self::ALICE, Catalog::P2_C, Language::French));
        self::assertSame([], $this->batches->recent(self::ALICE, 50));
    }

    public function test_same_client_request_id_returns_existing_batch_and_applies_nothing(): void
    {
        $this->catalog->willParse(Catalog::SET, '001*2', new QuickEntryResult([Catalog::line(Catalog::P1_C, Catalog::CARD_1, '001', 'C', 2)], []));
        $first = ($this->quickEntry)(new RecordQuickEntry(self::ALICE, Catalog::SET, 'fr', '001*2', self::REQUEST_1));
        self::assertFalse($first->replayed);

        $replay = ($this->quickEntry)(new RecordQuickEntry(self::ALICE, Catalog::SET, 'fr', '001*2', strtoupper(self::REQUEST_1)));

        self::assertTrue($replay->replayed);
        self::assertTrue($replay->batchId->equals($first->batchId));
        self::assertSame(2, $this->quantity(self::ALICE, Catalog::P1_C, Language::French));
        self::assertSame(0, $this->quantity(self::ALICE, Catalog::P2_C, Language::English));
        self::assertCount(1, $this->batches->recent(self::ALICE, 50));

        $adjustment = ($this->adjust)(new AdjustHolding(self::ALICE, Catalog::P1_C, 'fr', 1, self::REQUEST_2));
        self::assertFalse($adjustment->replayed);
        $adjustmentAgain = ($this->adjust)(new AdjustHolding(self::ALICE, Catalog::P1_C, 'fr', 1, self::REQUEST_2));
        self::assertTrue($adjustmentAgain->replayed);
        self::assertTrue($adjustmentAgain->batchId->equals($adjustment->batchId));
        self::assertSame(3, $this->quantity(self::ALICE, Catalog::P1_C, Language::French));

        // The identifier is unique per user: Bob's request with the same identifier is a new batch.
        $bobs = ($this->quickEntry)(new RecordQuickEntry(self::BOB, Catalog::SET, 'fr', '001*2', self::REQUEST_1));
        self::assertFalse($bobs->replayed);
        self::assertFalse($bobs->batchId->equals($first->batchId));
        self::assertSame(2, $this->quantity(self::BOB, Catalog::P1_C, Language::French));
    }

    public function test_an_identifier_recorded_by_another_kind_of_command_is_a_conflict_and_applies_nothing(): void
    {
        $this->catalog->willParse(Catalog::SET, '001*2', new QuickEntryResult([Catalog::line(Catalog::P1_C, Catalog::CARD_1, '001', 'C', 2)], []));
        ($this->quickEntry)(new RecordQuickEntry(self::ALICE, Catalog::SET, 'fr', '001*2', self::REQUEST_1));
        ($this->adjust)(new AdjustHolding(self::ALICE, Catalog::P1_C, 'fr', 1, self::REQUEST_2));

        foreach ([
            fn () => ($this->adjust)(new AdjustHolding(self::ALICE, Catalog::P2_C, 'en', 5, self::REQUEST_1)),
            fn () => ($this->quickEntry)(new RecordQuickEntry(self::ALICE, Catalog::SET, 'fr', '001*2', self::REQUEST_2)),
        ] as $conflicting) {
            try {
                $conflicting();
                self::fail('RequestIdConflict expected');
            } catch (RequestIdConflict) {
                self::addToAssertionCount(1);
            }
        }

        self::assertSame(3, $this->quantity(self::ALICE, Catalog::P1_C, Language::French));
        self::assertSame(0, $this->quantity(self::ALICE, Catalog::P2_C, Language::English));
        self::assertCount(2, $this->batches->recent(self::ALICE, 50));
    }

    public function test_a_replay_is_found_before_the_command_is_validated(): void
    {
        $this->catalog->willParse(Catalog::SET, '001*2', new QuickEntryResult([Catalog::line(Catalog::P1_C, Catalog::CARD_1, '001', 'C', 2)], []));
        $quickEntry = ($this->quickEntry)(new RecordQuickEntry(self::ALICE, Catalog::SET, 'fr', '001*2', self::REQUEST_1));
        $adjustment = ($this->adjust)(new AdjustHolding(self::ALICE, Catalog::P1_C, 'fr', 1, self::REQUEST_2));

        // An invalid language, or a null delta, no longer matters: the identifier was already recorded.
        $quickEntryReplay = ($this->quickEntry)(new RecordQuickEntry(self::ALICE, Catalog::SET, 'xx', '001*2', self::REQUEST_1));
        $adjustmentReplay = ($this->adjust)(new AdjustHolding(self::ALICE, Catalog::P1_C, 'xx', 0, self::REQUEST_2));

        self::assertTrue($quickEntryReplay->replayed);
        self::assertTrue($quickEntryReplay->batchId->equals($quickEntry->batchId));
        self::assertTrue($adjustmentReplay->replayed);
        self::assertTrue($adjustmentReplay->batchId->equals($adjustment->batchId));
    }

    public function test_adjust_adds_one_copy_in_an_adjustment_batch(): void
    {
        $batchId = ($this->adjust)(new AdjustHolding(self::ALICE, strtoupper(Catalog::P1_SR), 'de', 1, self::REQUEST_1))->batchId;

        $batch = $this->batches->get(self::ALICE, $batchId);
        self::assertSame(BatchKind::Adjustment, $batch->kind());
        self::assertSame(Catalog::SET, $batch->setId(), 'the set of the printing');
        self::assertSame(self::REQUEST_1, $batch->clientRequestId());
        self::assertSame([Catalog::P1_SR.'|de|1|1'], $this->movementsOf($batch));
        self::assertSame(1, $this->quantity(self::ALICE, Catalog::P1_SR, Language::German));
        $holding = $this->holding(self::ALICE, Catalog::P1_SR, Language::German);
        self::assertSame(Catalog::CARD_1, $holding->cardId());
        self::assertSame(Catalog::SET, $holding->setId());
    }

    public function test_adjust_unknown_printing_throws_printing_not_found(): void
    {
        try {
            ($this->adjust)(new AdjustHolding(self::ALICE, '0190d000-0000-7000-8000-000000000099', 'fr', 1, self::REQUEST_1));
            self::fail('PrintingNotFound expected');
        } catch (PrintingNotFound) {
        }

        self::assertSame([], $this->batches->recent(self::ALICE, 50));
    }

    public function test_adjust_delta_must_be_between_minus_999_and_999_without_zero(): void
    {
        foreach ([0, 1000, -1000] as $delta) {
            try {
                ($this->adjust)(new AdjustHolding(self::ALICE, Catalog::P1_C, 'fr', $delta, self::REQUEST_1));
                self::fail(\sprintf('InvalidDelta expected for %d', $delta));
            } catch (InvalidDelta) {
                self::addToAssertionCount(1);
            }
        }

        ($this->adjust)(new AdjustHolding(self::ALICE, Catalog::P1_C, 'fr', 999, self::REQUEST_1));
        ($this->adjust)(new AdjustHolding(self::ALICE, Catalog::P1_C, 'fr', -999, self::REQUEST_2));
        self::assertSame(0, $this->quantity(self::ALICE, Catalog::P1_C, Language::French));
        self::assertCount(2, $this->batches->recent(self::ALICE, 50));
    }

    public function test_adjust_with_an_invalid_language_throws_invalid_language(): void
    {
        $this->expectException(InvalidLanguage::class);

        ($this->adjust)(new AdjustHolding(self::ALICE, Catalog::P1_C, 'xx', 1, self::REQUEST_1));
    }

    public function test_adjust_removal_on_zero_throws_nothing_to_remove_and_creates_no_batch(): void
    {
        // No holding at all, then a holding kept at 0.
        foreach ([false, true] as $heldAtZero) {
            if ($heldAtZero) {
                $this->seed(self::ALICE, Catalog::P1_C, Language::French, 0);
            }
            try {
                ($this->adjust)(new AdjustHolding(self::ALICE, Catalog::P1_C, 'fr', -1, self::REQUEST_1));
                self::fail('NothingToRemove expected');
            } catch (NothingToRemove) {
                self::addToAssertionCount(1);
            }
        }

        self::assertSame([], $this->batches->recent(self::ALICE, 50));
        self::assertNull($this->batches->byClientRequestId(self::ALICE, self::REQUEST_1));
        self::assertSame(0, $this->quantity(self::ALICE, Catalog::P1_C, Language::French));
        self::assertCount(1, $this->holdings->forUpdate(self::ALICE, [[Catalog::P1_C, Language::French]]), 'no holding opened by a removal');
    }

    public function test_adjust_removal_beyond_stock_records_applied_delta(): void
    {
        $this->seed(self::ALICE, Catalog::P1_C, Language::French, 2);

        $batchId = ($this->adjust)(new AdjustHolding(self::ALICE, Catalog::P1_C, 'fr', -5, self::REQUEST_1))->batchId;

        self::assertSame([Catalog::P1_C.'|fr|-5|-2'], $this->movementsOf($this->batches->get(self::ALICE, $batchId)));
        self::assertSame(0, $this->quantity(self::ALICE, Catalog::P1_C, Language::French));
    }

    public function test_adjust_beyond_the_quantity_cap_applies_nothing(): void
    {
        $this->seed(self::ALICE, Catalog::P1_C, Language::French, 99_999);

        try {
            ($this->adjust)(new AdjustHolding(self::ALICE, Catalog::P1_C, 'fr', 1, self::REQUEST_1));
            self::fail('QuantityLimitReached expected');
        } catch (QuantityLimitReached) {
        }

        self::assertSame(99_999, $this->quantity(self::ALICE, Catalog::P1_C, Language::French));
        self::assertSame([], $this->batches->recent(self::ALICE, 50));
    }

    public function test_undo_reverses_applied_deltas_only(): void
    {
        $this->catalog->willParse(Catalog::SET, '001*3+002', new QuickEntryResult([
            Catalog::line(Catalog::P1_C, Catalog::CARD_1, '001', 'C', 3),
            Catalog::line(Catalog::P2_C, Catalog::CARD_2, '002', 'C', 1),
        ], []));
        $added = ($this->quickEntry)(new RecordQuickEntry(self::ALICE, Catalog::SET, 'fr', '001*3+002', self::REQUEST_1))->batchId;
        $this->clock->advance('+1 minute');
        $removed = ($this->adjust)(new AdjustHolding(self::ALICE, Catalog::P1_C, 'fr', -5, self::REQUEST_2))->batchId;
        self::assertSame([Catalog::P1_C.'|fr|-5|-3'], $this->movementsOf($this->batches->get(self::ALICE, $removed)));
        $this->clock->advance('+1 minute');

        $undoId = ($this->undo)(new UndoBatch(self::ALICE, $added));

        self::assertSame(0, $this->quantity(self::ALICE, Catalog::P1_C, Language::French));
        self::assertSame(0, $this->quantity(self::ALICE, Catalog::P2_C, Language::French));
        $undo = $this->batches->get(self::ALICE, $undoId);
        self::assertSame(BatchKind::Undo, $undo->kind());
        self::assertSame(Catalog::SET, $undo->setId());
        self::assertNull($undo->clientRequestId());
        self::assertSame('2026-12-20T10:02:00+00:00', $undo->createdAt()->format(\DATE_ATOM));
        self::assertSame([Catalog::P1_C.'|fr|-3|0', Catalog::P2_C.'|fr|-1|-1'], $this->movementsOf($undo));
        $original = $this->batches->get(self::ALICE, $added);
        self::assertTrue($original->undoBatchId()?->equals($undoId));
        self::assertSame('2026-12-20T10:02:00+00:00', $original->undoneAt()?->format(\DATE_ATOM));
        self::assertTrue($this->batches->get(self::ALICE, $removed)->canBeUndone());

        // Undoing the removal gives back the 3 copies actually removed, not the 5 asked for.
        $undoRemoval = ($this->undo)(new UndoBatch(self::ALICE, $removed));
        self::assertSame([Catalog::P1_C.'|fr|3|3'], $this->movementsOf($this->batches->get(self::ALICE, $undoRemoval)));
        self::assertSame(3, $this->quantity(self::ALICE, Catalog::P1_C, Language::French));
    }

    public function test_undo_skips_movements_that_applied_nothing(): void
    {
        $batch = Batch::open(self::ALICE, BatchKind::Adjustment, Catalog::SET, null, $this->clock->now());
        $batch->record(Catalog::P1_C, Language::French, -2, 0);
        $batch->record(Catalog::P2_C, Language::French, 1, 1);
        $this->batches->add($batch);
        $this->seed(self::ALICE, Catalog::P2_C, Language::French, 1);

        $undoId = ($this->undo)(new UndoBatch(self::ALICE, $batch->id()));

        self::assertSame([Catalog::P2_C.'|fr|-1|-1'], $this->movementsOf($this->batches->get(self::ALICE, $undoId)));
        self::assertSame(0, $this->quantity(self::ALICE, Catalog::P2_C, Language::French));
    }

    public function test_undo_twice_throws_batch_already_undone_without_change(): void
    {
        $added = ($this->adjust)(new AdjustHolding(self::ALICE, Catalog::P1_C, 'fr', 2, self::REQUEST_1))->batchId;
        $this->clock->advance('+1 minute');
        $undoId = ($this->undo)(new UndoBatch(self::ALICE, $added));
        ($this->adjust)(new AdjustHolding(self::ALICE, Catalog::P1_C, 'fr', 4, self::REQUEST_2));
        $this->clock->advance('+1 minute');

        try {
            ($this->undo)(new UndoBatch(self::ALICE, $added));
            self::fail('BatchAlreadyUndone expected');
        } catch (BatchAlreadyUndone) {
        }

        self::assertSame(4, $this->quantity(self::ALICE, Catalog::P1_C, Language::French));
        self::assertCount(3, $this->batches->recent(self::ALICE, 50));
        $original = $this->batches->get(self::ALICE, $added);
        self::assertTrue($original->undoBatchId()?->equals($undoId));
        self::assertSame('2026-12-20T10:01:00+00:00', $original->undoneAt()?->format(\DATE_ATOM));
    }

    public function test_undo_of_an_undo_batch_throws_batch_not_undoable_without_change(): void
    {
        $added = ($this->adjust)(new AdjustHolding(self::ALICE, Catalog::P1_C, 'fr', 2, self::REQUEST_1))->batchId;
        $undoId = ($this->undo)(new UndoBatch(self::ALICE, $added));

        try {
            ($this->undo)(new UndoBatch(self::ALICE, $undoId));
            self::fail('BatchNotUndoable expected');
        } catch (BatchNotUndoable) {
        }

        self::assertSame(0, $this->quantity(self::ALICE, Catalog::P1_C, Language::French));
        self::assertCount(2, $this->batches->recent(self::ALICE, 50));
        self::assertNull($this->batches->get(self::ALICE, $undoId)->undoneAt());
    }

    public function test_undo_other_users_batch_throws_not_found(): void
    {
        $bobs = ($this->adjust)(new AdjustHolding(self::BOB, Catalog::P1_C, 'fr', 2, self::REQUEST_1))->batchId;

        foreach ([$bobs, BatchId::generate()] as $batchId) {
            try {
                ($this->undo)(new UndoBatch(self::ALICE, $batchId));
                self::fail('BatchNotFound expected');
            } catch (BatchNotFound) {
                self::addToAssertionCount(1);
            }
        }

        self::assertSame(2, $this->quantity(self::BOB, Catalog::P1_C, Language::French));
        self::assertTrue($this->batches->get(self::BOB, $bobs)->canBeUndone());
        self::assertSame([], $this->batches->recent(self::ALICE, 50));
    }

    public function test_writes_take_per_user_lock(): void
    {
        $this->catalog->willParse(Catalog::SET, '001', new QuickEntryResult([Catalog::line(Catalog::P1_C, Catalog::CARD_1, '001', 'C', 1)], []));
        $lock = 'collection.holdings.'.self::ALICE;

        $added = ($this->quickEntry)(new RecordQuickEntry(strtoupper(self::ALICE), Catalog::SET, 'fr', '001', self::REQUEST_1))->batchId;
        self::assertSame([$lock], $this->transaction->locks);
        ($this->adjust)(new AdjustHolding(self::ALICE, Catalog::P1_C, 'fr', 1, self::REQUEST_2));
        self::assertSame([$lock, $lock], $this->transaction->locks);
        ($this->undo)(new UndoBatch(self::ALICE, $added));
        self::assertSame([$lock, $lock, $lock], $this->transaction->locks);
        (new OnUserDeletedRemoveCollection($this->holdings, $this->batches, $this->transaction))(
            new UserDeleted(UserId::fromString(self::ALICE), new \DateTimeImmutable()),
        );
        self::assertSame([$lock, $lock, $lock, $lock], $this->transaction->locks);

        ($this->adjust)(new AdjustHolding(self::BOB, Catalog::P1_C, 'fr', 1, self::REQUEST_3));
        self::assertSame([$lock, $lock, $lock, $lock, 'collection.holdings.'.self::BOB], $this->transaction->locks);
    }

    private function seed(string $userId, string $printingId, Language $language, int $quantity): void
    {
        $holding = Holding::open($userId, $printingId, $language, Catalog::CARD_1, Catalog::SET, new \DateTimeImmutable('2026-01-01'));
        if ($quantity > 0) {
            $holding->apply($quantity, new \DateTimeImmutable('2026-01-01'));
        }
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
