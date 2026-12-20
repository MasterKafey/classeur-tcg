<?php

declare(strict_types=1);

namespace App\Pricing\Application\Query;

final readonly class SetPrices
{
    /**
     * @param array<string, PriceView> $prices printing identifier => latest price; unpriced printings are absent
     */
    public function __construct(
        public ?string $priceDate,
        public array $prices,
    ) {
    }
}
