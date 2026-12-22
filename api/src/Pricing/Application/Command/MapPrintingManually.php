<?php

declare(strict_types=1);

namespace App\Pricing\Application\Command;

final readonly class MapPrintingManually
{
    /**
     * @param string $variant normal | foil (checked by the caller)
     */
    public function __construct(
        public string $printingId,
        public int $productId,
        public string $variant,
    ) {
    }
}
