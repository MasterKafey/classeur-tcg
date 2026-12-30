<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

final readonly class PrintingLinks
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
