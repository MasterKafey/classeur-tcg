<?php

declare(strict_types=1);

namespace App\Pricing\Application\Query;

/**
 * A printing of a set with the Cardmarket product that prices it, if any.
 */
final readonly class PrintingMappingView
{
    /**
     * @param string|null $englishName null when the card has no English name
     * @param string|null $productName null when there is no mapping or the product left the Cardmarket list
     */
    public function __construct(
        public string $printingId,
        public string $cardNumber,
        public ?string $englishName,
        public string $rarityCode,
        public string $finish,
        public ?int $productId,
        public ?string $productName,
        public ?string $variant,
        public ?string $origin,
    ) {
    }
}
