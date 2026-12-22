<?php

declare(strict_types=1);

namespace App\Pricing\Domain\Matching;

/**
 * A printing of the set to map, as the catalogue describes it.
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
    ) {
        $this->printingId = strtolower($printingId);
    }
}
