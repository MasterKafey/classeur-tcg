<?php

declare(strict_types=1);

namespace App\Collection\Application\EventHandler;

use App\Collection\Application\CollectionLock;
use App\Collection\Domain\Port\BatchRepository;
use App\Collection\Domain\Port\HoldingRepository;
use App\Identity\Domain\Event\UserDeleted;
use App\Shared\Application\EventHandler;
use App\Shared\Application\TransactionalSession;

/**
 * A deleted account holds nothing any more: its holdings, batches and movements are removed, under the lock of
 * its collection writes. Idempotent, so a redelivery of the (asynchronous) event is harmless.
 */
final readonly class OnUserDeletedRemoveCollection implements EventHandler
{
    public function __construct(
        private HoldingRepository $holdings,
        private BatchRepository $batches,
        private TransactionalSession $transaction,
    ) {
    }

    public function __invoke(UserDeleted $event): void
    {
        $userId = $event->userId->toString();

        $this->transaction->transactional(function () use ($userId): void {
            $this->holdings->deleteAllOf($userId);
            $this->batches->deleteAllOf($userId);
        }, CollectionLock::of($userId));
    }
}
