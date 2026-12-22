<?php

declare(strict_types=1);

namespace App\Collection\Application\Command;

use App\Catalog\Application\Command\WithdrawSetDemand;
use App\Collection\Domain\Port\FollowedSetRepository;
use App\Shared\Application\CommandBus;
use App\Shared\Application\CommandHandler;
use App\Shared\Application\TransactionalSession;

/**
 * Idempotent: the demand is withdrawn even when the set was not followed (a leftover demand must not stay).
 * The removal and the withdrawal are one transaction, under the same per-user lock as FollowSet: a set is never
 * left unfollowed with its demand still there (still synchronised for nobody), nor the other way round.
 */
final readonly class UnfollowSetHandler implements CommandHandler
{
    public function __construct(
        private FollowedSetRepository $followed,
        private CommandBus $commands,
        private TransactionalSession $transaction,
    ) {
    }

    public function __invoke(UnfollowSet $command): void
    {
        $userId = $command->userId;
        $setId = strtolower($command->setId);

        $this->transaction->transactional(function () use ($userId, $setId): void {
            $this->followed->remove($userId, $setId);
            $this->commands->dispatch(new WithdrawSetDemand($userId, $setId));
        }, 'collection.follow.'.$userId);
    }
}
