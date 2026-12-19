<?php

declare(strict_types=1);

namespace App\Collection\Application\Command;

use App\Catalog\Application\Command\RegisterSetDemand;
use App\Catalog\Domain\Exception\SetNotFound;
use App\Collection\Domain\Exception\FollowLimitReached;
use App\Collection\Domain\FollowedSet;
use App\Collection\Domain\Port\FollowedSetRepository;
use App\Shared\Application\CommandBus;
use App\Shared\Application\CommandHandler;
use App\Shared\Application\TransactionalSession;
use App\Shared\Domain\Clock;

/**
 * Follows a set (and asks Catalog to load it): idempotent, at most MAX_FOLLOWED sets per user.
 * The check and the write run under a per-user lock so that two concurrent follows cannot exceed the cap.
 */
final readonly class FollowSetHandler implements CommandHandler
{
    public const MAX_FOLLOWED = 300;

    public function __construct(
        private FollowedSetRepository $followed,
        private CommandBus $commands,
        private TransactionalSession $transaction,
        private Clock $clock,
    ) {
    }

    /**
     * @throws FollowLimitReached
     * @throws SetNotFound
     */
    public function __invoke(FollowSet $command): void
    {
        $userId = $command->userId;
        $setId = strtolower($command->setId);

        $this->transaction->transactional(function () use ($userId, $setId): void {
            if ($this->followed->isFollowed($userId, $setId)) {
                return;
            }
            if ($this->followed->countForUser($userId) >= self::MAX_FOLLOWED) {
                throw new FollowLimitReached();
            }

            // Loads the set first: an unknown set fails here, before anything is recorded.
            $this->commands->dispatch(new RegisterSetDemand($userId, $setId));
            $this->followed->add(new FollowedSet($userId, $setId, $this->clock->now()));
        }, 'collection.follow.'.$userId);
    }
}
