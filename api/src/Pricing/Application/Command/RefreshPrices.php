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
     * @param list<string>|null $setIds null = every followed and ready set of the game; otherwise those of them only
     */
    public function __construct(
        public string $game,
        public ?array $setIds = null,
    ) {
    }
}
