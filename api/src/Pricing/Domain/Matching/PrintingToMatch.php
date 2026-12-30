<?php

declare(strict_types=1);

namespace App\Pricing\Domain\Matching;

/**
 * A printing of the set to map, as the catalogue describes it; $number is the number of its card, for the
 * strategies that need it.
 */
final readonly class PrintingToMatch
{
    public string $printingId;

    public function __construct(
        string $printingId,
        public string $cardId,
        public string $englishName,
        public string $rarityCode,
        public int $raritySortOrder,
        public string $finish,
        public ?int $cardmarketId = null,
        public string $number = '',
    ) {
        $this->printingId = strtolower($printingId);
    }
}
