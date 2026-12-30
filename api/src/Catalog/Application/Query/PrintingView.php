<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

use App\Catalog\Domain\PrintingDetails;

/**
 * Read model of a printing for the other contexts: which card, of which set, in which rarity.
 */
final readonly class PrintingView
{
    /**
     * @param array<string, string> $cardNames       language => name
     * @param string                $finish          normal | foil | etched | holo | reverse | pokeball | masterball | cosmos | beta
     * @param int                   $raritySortOrder order of the rarity inside its game (lowest first)
     * @param ?int                  $cardmarketId    product id on Cardmarket of the printing, else of its card, when the source knows it
     */
    public function __construct(
        public string $printingId,
        public string $cardId,
        public string $setId,
        public string $game,
        public string $setCode,
        public string $setName,
        public string $number,
        public array $cardNames,
        public string $rarityCode,
        public string $rarityLabel,
        public string $rarityShortLabel,
        public string $finish,
        public int $raritySortOrder,
        public ?int $cardmarketId = null,
    ) {
    }

    public static function fromDetails(PrintingDetails $details): self
    {
        return new self(
            $details->printingId->toString(),
            $details->cardId->toString(),
            $details->setId->toString(),
            $details->game->toString(),
            $details->setCode,
            $details->setName,
            $details->number,
            $details->cardNames->toArray(),
            $details->rarityCode->toString(),
            $details->rarityLabel,
            $details->rarityShortLabel,
            $details->finish->value,
            $details->raritySortOrder,
            $details->cardmarketId,
        );
    }
}
