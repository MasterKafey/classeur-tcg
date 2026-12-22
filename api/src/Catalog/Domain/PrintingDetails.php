<?php

declare(strict_types=1);

namespace App\Catalog\Domain;

/**
 * Read model of one printing with what identifies it for a person: its card, its set and its rarity.
 */
final readonly class PrintingDetails
{
    public function __construct(
        public PrintingId $printingId,
        public CardId $cardId,
        public SetId $setId,
        public GameCode $game,
        public string $setCode,
        public string $setName,
        public string $number,
        public LocalizedNames $cardNames,
        public RarityCode $rarityCode,
        public string $rarityLabel,
        public string $rarityShortLabel,
        public Finish $finish,
        public int $raritySortOrder,
        public ?int $cardmarketId = null,
    ) {
    }
}
