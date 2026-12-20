<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

/**
 * A followed set whose content is ready: the sets that are worth pricing.
 */
final readonly class PricedSetView
{
    public function __construct(
        public string $setId,
        public string $game,
        public string $setCode,
    ) {
    }
}
