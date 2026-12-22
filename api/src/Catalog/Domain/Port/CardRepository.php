<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Port;

use App\Catalog\Domain\Card;
use App\Catalog\Domain\SetId;

interface CardRepository
{
    public function save(Card $card): void;

    /**
     * @return list<Card> with their printings
     */
    public function ofSet(SetId $setId): array;

    /**
     * Among $setIds, those with at least one card without a stored image, in the order of $setIds, each once.
     *
     * @param list<SetId> $setIds
     *
     * @return list<SetId>
     */
    public function setIdsWithMissingImages(array $setIds): array;
}
