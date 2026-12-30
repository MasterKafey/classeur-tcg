<?php

declare(strict_types=1);

namespace App\Collection\Application\Catalog;

use App\Catalog\Application\Port\PrintingHoldings;
use App\Collection\Application\CollectionLock;
use App\Collection\Domain\Exception\QuantityLimitReached;
use App\Collection\Domain\Holding;
use App\Collection\Domain\Port\BatchRepository;
use App\Collection\Domain\Port\HoldingRepository;
use App\Shared\Application\TransactionalSession;
use App\Shared\Domain\Clock;

/**
 * The catalogue removes a duplicate card row (a second row of the same physical card, left by an older
 * synchronisation): what each user holds of its printing goes onto the printing kept, the quantities of a language
 * adding up, and the movements recorded of it are rewritten so that an undo applies to the printing kept. One
 * transaction per user, under the lock of the user's collection writes; nested in the catalogue's transaction, a
 * failure rolls everything back.
 */
final readonly class TransferHeldPrinting implements PrintingHoldings
{
    public function __construct(
        private HoldingRepository $holdings,
        private BatchRepository $batches,
        private TransactionalSession $transaction,
        private Clock $clock,
    ) {
    }

    /**
     * @throws QuantityLimitReached when a sum would exceed Holding::MAX_QUANTITY
     */
    #[\Override]
    public function transfer(string $fromPrintingId, string $toPrintingId, string $toCardId): void
    {
        $users = array_values(array_unique([
            ...$this->holdings->usersHolding($fromPrintingId),
            ...$this->batches->usersWithMovementsOf($fromPrintingId),
        ]));
        sort($users);

        foreach ($users as $userId) {
            $this->transaction->transactional(function () use ($userId, $fromPrintingId, $toPrintingId, $toCardId): void {
                $now = $this->clock->now();
                $held = $this->holdings->ofPrinting($userId, $fromPrintingId);
                $targets = $this->holdings->forUpdate($userId, array_map(
                    static fn (Holding $holding): array => [$toPrintingId, $holding->language()],
                    $held,
                ));

                $changed = [];
                foreach ($held as $holding) {
                    $key = Holding::keyOf($toPrintingId, $holding->language());
                    $target = $targets[$key] ??= Holding::open($userId, $toPrintingId, $holding->language(), $toCardId, $holding->setId(), $now);
                    if ($holding->quantity() > 0) {
                        $target->apply($holding->quantity(), $now);
                    }
                    $changed[$key] = $target;
                    $this->holdings->delete($holding);
                }
                if ([] !== $changed) {
                    $this->holdings->save(...array_values($changed));
                }
                $this->batches->moveMovements($userId, $fromPrintingId, $toPrintingId);
            }, CollectionLock::of($userId));
        }
    }
}
