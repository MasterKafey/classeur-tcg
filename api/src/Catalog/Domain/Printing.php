<?php

declare(strict_types=1);

namespace App\Catalog\Domain;

final readonly class Printing
{
    public function __construct(
        private PrintingId $id,
        private CardId $cardId,
        private RarityCode $rarity,
        private Finish $finish,
    ) {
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
}
