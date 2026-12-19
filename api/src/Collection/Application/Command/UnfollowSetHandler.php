<?php

declare(strict_types=1);

namespace App\Collection\Application\Command;

use App\Catalog\Application\Command\WithdrawSetDemand;
use App\Collection\Domain\Port\FollowedSetRepository;
use App\Shared\Application\CommandBus;
use App\Shared\Application\CommandHandler;

/**
 * Idempotent: the demand is withdrawn even when the set was not followed (a leftover demand must not stay).
 */
final readonly class UnfollowSetHandler implements CommandHandler
{
    public function __construct(
        private FollowedSetRepository $followed,
        private CommandBus $commands,
    ) {
    }

    public function __invoke(UnfollowSet $command): void
    {
        $userId = $command->userId;
        $setId = strtolower($command->setId);

        $this->followed->remove($userId, $setId);
        $this->commands->dispatch(new WithdrawSetDemand($userId, $setId));
    }
}
