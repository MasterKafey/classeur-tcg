<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Port;

use App\Catalog\Domain\Card;
use App\Catalog\Domain\CardId;
use App\Catalog\Domain\PrintingDetails;
use App\Catalog\Domain\PrintingId;
use App\Catalog\Domain\SetId;

interface CardRepository
{
    public function save(Card $card): void;

    /**
     * Removes $duplicate, a second row of the card $kept stands for (left by an older synchronisation of the set),
     * with its printings; its name corrections go to $kept. What the collections hold of it must have been moved
     * first (PrintingHoldings).
     */
    public function removeDuplicate(Card $duplicate, Card $kept): void;

    /**
     * The card with its printings, or null when unknown.
     */
    public function find(CardId $id): ?Card;

    /**
     * The same as find(), read from the storage again: what was written since the card was loaded (a merge of its
     * set) is not hidden by a copy the repository kept in memory.
     */
    public function findFresh(CardId $id): ?Card;

    /**
     * @return list<Card> with their printings
     */
    public function ofSet(SetId $setId): array;

    /**
     * Among $setIds, those with at least one card without a stored image that no download failed for since
     * $attemptedBefore (never tried, or last tried before it), in the order of $setIds, each once.
     *
     * @param list<SetId> $setIds
     *
     * @return list<SetId>
     */
    public function setIdsWithMissingImages(array $setIds, \DateTimeImmutable $attemptedBefore): array;

    /**
     * The known printings among $ids, in the order of $ids, each once, with their card, set and rarity;
     * unknown ids are ignored. One query.
     *
     * @param list<PrintingId> $ids
     *
     * @return list<PrintingDetails>
     */
    public function printingDetails(array $ids): array;

    /**
     * Number of cards of each of $setIds, keyed by set id; a set without cards is absent. One query.
     *
     * @param list<SetId> $setIds
     *
     * @return array<string, int>
     */
    public function countBySets(array $setIds): array;

    /**
     * The number of each card of $setIds, by set id then card id; a set without cards is absent. One query.
     *
     * @param list<SetId> $setIds
     *
     * @return array<string, array<string, string>> set id => (card id => number)
     */
    public function numbersBySets(array $setIds): array;
}
