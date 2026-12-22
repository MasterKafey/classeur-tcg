<?php

declare(strict_types=1);

namespace App\Pricing\Application\EventHandler;

use App\Catalog\Domain\Event\SetContentSynced;
use App\Pricing\Application\Command\RefreshPrices;
use App\Shared\Application\AsyncCommandBus;
use App\Shared\Application\EventHandler;

/**
 * A set that has just become ready gets its prices the same day (from the cached files), without waiting for
 * the next morning. A game without pricing module is ignored by the refresh itself.
 */
final readonly class OnSetContentSyncedRefreshPrices implements EventHandler
{
    public function __construct(private AsyncCommandBus $bus)
    {
    }

    public function __invoke(SetContentSynced $event): void
    {
        $this->bus->dispatchAsync(new RefreshPrices($event->game, [$event->setId]));
    }
}
