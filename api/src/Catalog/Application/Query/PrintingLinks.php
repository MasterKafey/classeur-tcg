<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

final readonly class PrintingLinks
{
    public function __construct(
        public string $cardmarketUrl,
        public string $ebayUrl,
    ) {
    }
}
