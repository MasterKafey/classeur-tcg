<?php

declare(strict_types=1);

namespace App\Catalog\Application\Command;

use App\Catalog\Application\Identifiers;
use App\Catalog\Domain\Port\SetRepository;
use App\Shared\Application\AsyncCommandBus;
use App\Shared\Application\CommandHandler;
use App\Shared\Domain\Clock;

/**
 * An administrator synchronises a set again, whatever its status: even ready, and also queued or syncing, so that
 * a set stuck there can be recovered (a duplicate run is harmless, merges being serialised per set).
 */
final readonly class ForceSetSyncHandler implements CommandHandler
{
    public function __construct(
        private SetRepository $sets,
        private AsyncCommandBus $bus,
        private Clock $clock,
    ) {
    }

    public function __invoke(ForceSetSync $command): void
    {
        $set = $this->sets->get(Identifiers::setId($command->setId));

        if ($this->sets->transitionToQueued($set->id(), true, $this->clock->now())) {
            $this->bus->dispatchAsync(new SyncSetContent($set->id()->toString()));
        }
    }
}
