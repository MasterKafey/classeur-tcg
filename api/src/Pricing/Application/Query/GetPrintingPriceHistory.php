<?php

declare(strict_types=1);

namespace App\Pricing\Application\Query;

final readonly class GetPrintingPriceHistory
{
    public function __construct(
        public string $printingId,
        public int $days = 365,
    ) {
    }
}
