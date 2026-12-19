<?php

declare(strict_types=1);

namespace App\Catalog\Application\Command;

use App\Catalog\Application\Identifiers;
use App\Catalog\Domain\Port\SetRepository;
use App\Shared\Application\AsyncCommandBus;
use App\Shared\Application\CommandHandler;

/**
 * An administrator synchronises a set again, even a ready one. A set already queued or syncing is left alone.
 */
final readonly class ForceSetSyncHandler implements CommandHandler
{
    public function __construct(
        private SetRepository $sets,
        private AsyncCommandBus $bus,
    ) {
    }

    public function __invoke(ForceSetSync $command): void
    {
        $set = $this->sets->get(Identifiers::setId($command->setId));

        if ($this->sets->transitionToQueued($set->id(), true)) {
            $this->bus->dispatchAsync(new SyncSetContent($set->id()->toString()));
        }
    }
}
