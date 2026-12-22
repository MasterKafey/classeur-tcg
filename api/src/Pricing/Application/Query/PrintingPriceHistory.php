<?php

declare(strict_types=1);

namespace App\Pricing\Application\Query;

final readonly class PrintingPriceHistory
{
    /**
     * @param list<PriceView> $history by ascending date
     */
    public function __construct(
        public ?PriceView $latest,
        public array $history,
        public ?string $mappingOrigin,
    ) {
    }
}
