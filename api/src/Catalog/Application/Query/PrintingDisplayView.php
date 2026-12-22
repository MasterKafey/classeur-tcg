<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

/**
 * What the other contexts need to show a printing: its card, set, rarity (code and order) and image.
 */
final readonly class PrintingDisplayView
{
    /**
     * @param array<string, string> $names           language => name
     * @param int                   $raritySortOrder order of the rarity inside its game (lowest first, 900 when unknown)
     * @param ?string               $imageKey        the image of the printing, else the one of the card; null when neither is stored
     */
    public function __construct(
        public string $printingId,
        public string $cardId,
        public string $setId,
        public string $setCode,
        public string $setName,
        public string $game,
        public string $number,
        public array $names,
        public string $rarity,
        public int $raritySortOrder,
        public ?string $imageKey,
    ) {
    }
}
