<?php

declare(strict_types=1);

namespace App\Catalog\Domain;

final class Printing
{
    /**
     * @param ?int $cardmarketId product id on Cardmarket of this printing, when the source gives one apart from
     *                           the card's; readers fall back on the card's id
     */
    public function __construct(
        private readonly PrintingId $id,
        private readonly CardId $cardId,
        private readonly RarityCode $rarity,
        private readonly Finish $finish,
        private ?int $cardmarketId = null,
    ) {
    }

    /**
     * The id given by the source follows it, but a source that does not know it (null) never erases a known one.
     */
    public function refreshCardmarketId(?int $cardmarketId): void
    {
        if (null !== $cardmarketId) {
            $this->cardmarketId = $cardmarketId;
        }
    }

    public function id(): PrintingId
    {
        return $this->id;
    }

    public function cardId(): CardId
    {
        return $this->cardId;
    }

    public function rarity(): RarityCode
    {
        return $this->rarity;
    }

    public function finish(): Finish
    {
        return $this->finish;
    }

    public function cardmarketId(): ?int
    {
        return $this->cardmarketId;
    }
}
