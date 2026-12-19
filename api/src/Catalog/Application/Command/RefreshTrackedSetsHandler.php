<?php

declare(strict_types=1);

namespace App\Catalog\Application\Command;

use App\Catalog\Domain\Port\SetRepository;
use App\Shared\Application\AsyncCommandBus;
use App\Shared\Application\CommandHandler;
use App\Shared\Domain\Clock;

/**
 * Queues again the followed sets that failed or whose content is more than a week old.
 * The sets nobody follows any more are left as they are.
 */
final readonly class RefreshTrackedSetsHandler implements CommandHandler
{
    public const MAX_AGE = '-7 days';

    public function __construct(
        private SetRepository $sets,
        private AsyncCommandBus $bus,
        private Clock $clock,
    ) {
    }

    public function __invoke(RefreshTrackedSets $command): void
    {
        foreach ($this->sets->trackedSetsToRefresh($this->clock->now()->modify(self::MAX_AGE)) as $set) {
            // Forced, so that a ready set may move too; a set queued or syncing meanwhile stays as it is.
            if ($this->sets->transitionToQueued($set->id(), true)) {
                $this->bus->dispatchAsync(new SyncSetContent($set->id()->toString()));
            }
        }
    }
}
