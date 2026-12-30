<?php

declare(strict_types=1);

namespace App\Catalog\Domain;

final readonly class MarketLinks
{
    /**
     * @param ?string $cardmarketUrl null when no Cardmarket page is known for the game
     */
    public function __construct(
        public ?string $cardmarketUrl,
        public string $ebayUrl,
    ) {
    }
}
