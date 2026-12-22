<?php

declare(strict_types=1);

namespace App\LegacyImport\Application\Port;

/**
 * The database of the old site (site/), read once to bring its data into Classeur. Never written.
 */
interface LegacySource
{
    /**
     * Identifiers of the accounts of the old site, in alphabetical order.
     *
     * @return list<string>
     */
    public function users(): array;

    /**
     * @return list<LegacySet> by code
     */
    public function sets(): array;

    /**
     * @return list<LegacyCard> by set code then number
     */
    public function cards(): array;

    /**
     * Holdings of one account with a quantity above zero; an unknown identifier has none (empty list).
     *
     * @return list<LegacyHolding> by set code, number then rarity
     */
    public function holdings(string $legacyUser): array;

    /**
     * @return list<LegacyPrice> by date, set code, number then rarity
     */
    public function prices(): array;
}
