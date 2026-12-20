<?php

declare(strict_types=1);

namespace App\Collection\Application\Command;

use App\Collection\Application\CollectionLock;
use App\Collection\Domain\Batch;
use App\Collection\Domain\BatchId;
use App\Collection\Domain\BatchKind;
use App\Collection\Domain\Exception\BatchAlreadyUndone;
use App\Collection\Domain\Exception\BatchNotFound;
use App\Collection\Domain\Exception\BatchNotUndoable;
use App\Collection\Domain\Exception\QuantityLimitReached;
use App\Collection\Domain\Holding;
use App\Collection\Domain\Movement;
use App\Collection\Domain\Port\BatchRepository;
use App\Collection\Domain\Port\HoldingRepository;
use App\Shared\Application\CommandHandler;
use App\Shared\Application\TransactionalSession;
use App\Shared\Domain\Clock;

/**
 * Undoes one of the user's batches with an undo batch: each movement asks the opposite of the delta the original
 * one actually applied, itself stopped at 0; a movement that applied nothing has nothing to reverse.
 */
final readonly class UndoBatchHandler implements CommandHandler
{
    public function __construct(
        private HoldingRepository $holdings,
        private BatchRepository $batches,
        private TransactionalSession $transaction,
        private Clock $clock,
    ) {
    }

    /**
     * @return BatchId the identifier of the undo batch
     *
     * @throws BatchNotFound        for an unknown batch or one of another user
     * @throws BatchAlreadyUndone
     * @throws BatchNotUndoable     for an undo batch
     * @throws QuantityLimitReached when giving copies back would exceed the cap; nothing is changed
     */
    public function __invoke(UndoBatch $command): BatchId
    {
        $userId = $command->userId;

        return $this->transaction->transactional(function () use ($command, $userId): BatchId {
            $original = $this->batches->get($userId, $command->batchId);
            $now = $this->clock->now();
            $undo = Batch::open($userId, BatchKind::Undo, $original->setId(), null, $now);
            $original->recordUndo($undo->id(), $now);

            $reversed = array_values(array_filter($original->movements(), static fn (Movement $movement): bool => 0 !== $movement->appliedDelta()));
            $holdings = $this->holdings->forUpdate(
                $userId,
                array_map(static fn (Movement $movement): array => [$movement->printingId(), $movement->language()], $reversed),
            );
            foreach ($reversed as $movement) {
                $holding = $holdings[Holding::keyOf($movement->printingId(), $movement->language())]
                    ?? throw new \LogicException(\sprintf('The batch %s applied copies of a holding that no longer exists.', $original->id()->toString()));
                $applied = $holding->apply(-$movement->appliedDelta(), $now);
                $undo->record($movement->printingId(), $movement->language(), -$movement->appliedDelta(), $applied);
            }

            $this->holdings->save(...$holdings);
            $this->batches->add($undo);
            $this->batches->markUndone($userId, $original->id(), $undo->id(), $now);

            return $undo->id();
        }, CollectionLock::of($userId));
    }
}
