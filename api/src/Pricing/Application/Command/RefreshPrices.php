<?php

declare(strict_types=1);

namespace App\Pricing\Application\Command;

/**
 * Downloads the Cardmarket files of a game (each at most once every 20 hours), maps the sets and records the
 * day's prices. Queued with AsyncCommandBus: a failure of the source is retried by the worker.
 */
final readonly class RefreshPrices
{
    /**
     * @param list<string>|null $setIds            null = every followed and ready set of the game; otherwise those of them only
     * @param bool              $skipIfPricedToday the catch-up run: nothing is done when a price of today (Europe/Paris) is
     *                                             already recorded for the mapped printings of these sets
     */
    public function __construct(
        public string $game,
        public ?array $setIds = null,
        public bool $skipIfPricedToday = false,
    ) {
    }
}
