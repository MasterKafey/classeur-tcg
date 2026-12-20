<?php

declare(strict_types=1);

namespace App\Pricing\Domain\Matching;

use App\Pricing\Domain\PriceVariant;
use App\Pricing\Domain\ProductId;

/**
 * A mapping computed by a strategy. Its origin is decided when it is saved (heuristic for the name-and-order one).
 */
final readonly class ProposedMapping
{
    public function __construct(
        public string $printingId,
        public ProductId $productId,
        public PriceVariant $variant,
    ) {
    }
}
