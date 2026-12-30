<?php

declare(strict_types=1);

namespace App\Collection\Domain\Port;

use App\Collection\Domain\Holding;
use App\Collection\Domain\Language;
use App\Collection\Domain\SetProgress;

interface HoldingRepository
{
    /**
     * The user's holdings for these printings and languages, locked until the end of the transaction.
     * Holdings that do not exist yet are absent from the result.
     *
     * @param list<array{string, Language}> $keys printing identifier and language
     *
     * @return array<string, Holding> keyed by Holding::keyOf() ("printingId|language")
     */
    public function forUpdate(string $userId, array $keys): array;

    /**
     * Inserts new holdings and updates the quantity and date of existing ones (same identifier).
     *
     * @throws \LogicException when another holding already exists for the same user, printing and language
     */
    public function save(Holding ...$holdings): void;

    /**
     * @return list<Holding> the user's holdings of the set with a quantity above 0, by printing then language
     */
    public function ofSet(string $userId, string $setId): array;

    /**
     * @return list<Holding> all the user's holdings with a quantity above 0, by printing then language
     */
    public function allOf(string $userId): array;

    /**
     * @param list<string> $setIds
     *
     * @return array<string, SetProgress> keyed by set identifier, one entry per requested set (zeros when nothing is held)
     */
    public function progress(string $userId, array $setIds): array;

    /**
     * The cards the user holds in at least one copy (any printing, any language), by set.
     *
     * @param list<string> $setIds
     *
     * @return array<string, list<string>> lower-case set id => card ids; a set without any card held is absent
     */
    public function ownedCardIds(string $userId, array $setIds): array;

    /**
     * The printings the user holds, languages added together, quantities above 0 only.
     *
     * @param string|null $setId restricts the result to the printings of this set
     *
     * @return array<string, array{setId: string, quantity: int}> keyed by printing identifier, by ascending identifier
     */
    public function quantitiesByPrinting(string $userId, ?string $setId): array;

    /**
     * Idempotent.
     */
    public function deleteAllOf(string $userId): void;

    /**
     * @return list<string> the users holding (or having held: quantity 0) copies of the printing, each once
     */
    public function usersHolding(string $printingId): array;

    /**
     * The user's holdings of the printing, one per language, locked for update (FOR UPDATE).
     *
     * @return list<Holding>
     */
    public function ofPrinting(string $userId, string $printingId): array;

    public function delete(Holding $holding): void;
}
