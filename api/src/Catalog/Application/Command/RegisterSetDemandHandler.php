<?php

declare(strict_types=1);

namespace App\Catalog\Application\Command;

use App\Catalog\Application\Identifiers;
use App\Catalog\Domain\Port\SetDemandRepository;
use App\Catalog\Domain\Port\SetRepository;
use App\Shared\Application\AsyncCommandBus;
use App\Shared\Application\CommandHandler;
use App\Shared\Domain\Clock;

/**
 * Someone wants this set's content: idempotent, and queues its synchronisation when it is not loaded.
 */
final readonly class RegisterSetDemandHandler implements CommandHandler
{
    public function __construct(
        private SetRepository $sets,
        private SetDemandRepository $demands,
        private AsyncCommandBus $bus,
        private Clock $clock,
    ) {
    }

    public function __invoke(RegisterSetDemand $command): void
    {
        $set = $this->sets->get(Identifiers::setId($command->setId));

        $this->demands->add($command->userId, $set->id());

        // Only from listed or failed, atomically: concurrent demands queue a single synchronisation.
        if ($this->sets->transitionToQueued($set->id(), false, $this->clock->now())) {
            $this->bus->dispatchAsync(new SyncSetContent($set->id()->toString()));
        }
    }
}
