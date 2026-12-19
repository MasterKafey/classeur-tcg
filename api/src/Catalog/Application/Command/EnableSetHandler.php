<?php

declare(strict_types=1);

namespace App\Catalog\Application\Command;

use App\Catalog\Application\Identifiers;
use App\Catalog\Domain\Port\SetRepository;
use App\Shared\Application\AsyncCommandBus;
use App\Shared\Application\CommandHandler;
use App\Shared\Domain\Clock;

/**
 * An administrator makes a set followed (or not) for everyone. Enabling queues its content when it is not loaded.
 */
final readonly class EnableSetHandler implements CommandHandler
{
    public function __construct(
        private SetRepository $sets,
        private AsyncCommandBus $bus,
        private Clock $clock,
    ) {
    }

    public function __invoke(EnableSet $command): void
    {
        $set = $this->sets->get(Identifiers::setId($command->setId));
        $set->enable($command->enabled);
        $this->sets->save($set);

        if ($command->enabled && $this->sets->transitionToQueued($set->id(), false, $this->clock->now())) {
            $this->bus->dispatchAsync(new SyncSetContent($set->id()->toString()));
        }
    }
}
