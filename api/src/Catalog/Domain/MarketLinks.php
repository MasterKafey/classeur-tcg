<?php

declare(strict_types=1);

namespace App\Catalog\Domain;

final readonly class MarketLinks
{
    public function __construct(
        public string $cardmarketUrl,
        public string $ebayUrl,
    ) {
    }
}
