<?php

declare(strict_types=1);

namespace App\Pricing\Application\Port;

use App\Pricing\Application\Exception\PriceSourceUnavailable;
use App\Pricing\Domain\MarketProduct;

/**
 * The single-card products of a game at Cardmarket, as of $createdAt.
 */
final readonly class ProductList
{
    /**
     * @param iterable<MarketProduct> $products lazy: read from the file while iterated, may throw PriceSourceUnavailable
     */
    public function __construct(
        public \DateTimeImmutable $createdAt,
        public iterable $products,
    ) {
    }
}
