<?php

declare(strict_types=1);

namespace App\Pricing\Domain;

/**
 * A single-card product of the Cardmarket product list: its English name and the Cardmarket expansion it
 * belongs to.
 */
final readonly class MarketProduct
{
    public function __construct(
        public string $game,
        public ProductId $productId,
        public string $name,
        public int $expansionId,
    ) {
    }
}
