<?php

declare(strict_types=1);

namespace App\Pricing\Application\Port;

/**
 * The Cardmarket price guide of a game, for one day.
 */
final readonly class PriceGuide
{
    /**
     * @param string               $date    Y-m-d, the date of the file's createdAt in Europe/Paris
     * @param iterable<GuideEntry> $entries lazy: read from the file while iterated, may throw PriceSourceUnavailable
     */
    public function __construct(
        public string $date,
        public iterable $entries,
    ) {
    }
}
