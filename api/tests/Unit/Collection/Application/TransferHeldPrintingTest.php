<?php

declare(strict_types=1);

namespace App\Tests\Unit\Collection\Application;

use App\Collection\Application\Catalog\TransferHeldPrinting;
use App\Collection\Application\CollectionLock;
use App\Collection\Domain\Batch;
use App\Collection\Domain\BatchKind;
use App\Collection\Domain\Exception\QuantityLimitReached;
use App\Collection\Domain\Holding;
use App\Collection\Domain\HoldingId;
use App\Collection\Domain\Language;
use App\Tests\Collection\InMemory\InMemoryBatchRepository;
use App\Tests\Collection\InMemory\InMemoryHoldingRepository;
use App\Tests\Shared\FrozenClock;
use App\Tests\Shared\ImmediateTransactionalSession;
use PHPUnit\Framework\TestCase;

/**
 * A duplicate card row of the catalogue (LOB-005 Celtic Guardian, left by the old numbering) gives what the
 * collections hold of its printing to the printing of the row kept for the same card.
 */
final class TransferHeldPrintingTest extends TestCase
{
    private const USER = '0194f2d0-0000-7000-8000-00000000000a';
    private const OTHER = '0194f2d0-0000-7000-8000-00000000000b';
    private const SET = '0194f2d0-0000-7000-8000-0000000000ff';
    private const FROM = '0194f2d0-0000-7000-8000-000000000001';
    private const TO = '0194f2d0-0000-7000-8000-000000000002';
    private const FROM_CARD = '0194f2d0-0000-7000-8000-000000000011';
    private const TO_CARD = '0194f2d0-0000-7000-8000-000000000012';

    private InMemoryHoldingRepository $holdings;
    private InMemoryBatchRepository $batches;
    private ImmediateTransactionalSession $transaction;
    private TransferHeldPrinting $transfer;

    protected function setUp(): void
    {
        $this->holdings = new InMemoryHoldingRepository();
        $this->batches = new InMemoryBatchRepository();
        $this->transaction = new ImmediateTransactionalSession();
        $this->transfer = new TransferHeldPrinting($this->holdings, $this->batches, $this->transaction, new FrozenClock('2026-12-31 10:00:00'));
    }

    public function test_copies_of_both_rows_add_up_per_user_and_language_and_movements_follow(): void
    {
        $this->hold(self::USER, self::FROM, Language::French, self::FROM_CARD, 2);
        $this->hold(self::USER, self::FROM, Language::English, self::FROM_CARD, 3);
        $this->hold(self::USER, self::TO, Language::French, self::TO_CARD, 1);
        $this->hold(self::OTHER, self::FROM, Language::French, self::FROM_CARD, 0);
        $batch = Batch::open(self::USER, BatchKind::QuickEntry, self::SET, null, new \DateTimeImmutable('2026-12-01'));
        $batch->record(self::FROM, Language::French, 2, 2);
        $batch->record(self::TO, Language::French, 1, 1);
        $this->batches->add($batch);

        $this->transfer->transfer(self::FROM, self::TO, self::TO_CARD);

        self::assertSame([], $this->holdings->ofPrinting(self::USER, self::FROM));
        self::assertSame([], $this->holdings->ofPrinting(self::OTHER, self::FROM));
        $to = [];
        foreach ([...$this->holdings->ofPrinting(self::USER, self::TO), ...$this->holdings->ofPrinting(self::OTHER, self::TO)] as $holding) {
            $to[$holding->userId().'|'.$holding->language()->value] = [$holding->quantity(), $holding->cardId(), $holding->setId()];
        }
        ksort($to);
        self::assertSame([
            self::USER.'|en' => [3, self::TO_CARD, self::SET],
            self::USER.'|fr' => [3, self::TO_CARD, self::SET],
            self::OTHER.'|fr' => [0, self::TO_CARD, self::SET],
        ], $to);
        self::assertSame([self::TO, self::TO], array_map(static fn ($m): string => $m->printingId(), $this->batches->allOf(self::USER)[0]->movements()));
        self::assertSame([CollectionLock::of(self::USER), CollectionLock::of(self::OTHER)], $this->transaction->locks, 'one transaction per user, under the lock of its collection writes');
    }

    public function test_a_sum_beyond_the_limit_moves_nothing_and_throws(): void
    {
        $this->hold(self::USER, self::FROM, Language::French, self::FROM_CARD, Holding::MAX_QUANTITY);
        $this->hold(self::USER, self::TO, Language::French, self::TO_CARD, 1);

        $this->expectException(QuantityLimitReached::class);

        $this->transfer->transfer(self::FROM, self::TO, self::TO_CARD);
    }

    private function hold(string $user, string $printing, Language $language, string $card, int $quantity): void
    {
        $this->holdings->save(new Holding(HoldingId::generate(), $user, $printing, $language, $card, self::SET, $quantity, new \DateTimeImmutable('2026-12-01')));
    }
}
