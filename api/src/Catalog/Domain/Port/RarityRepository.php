<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Port;

use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Rarity;

interface RarityRepository
{
    /**
     * Inserts or updates each rarity, matched on (game, code).
     *
     * @param list<Rarity> $rarities
     */
    public function upsertAll(GameCode $game, array $rarities): void;

    /**
     * @return list<Rarity> sorted by sort order
     */
    public function ofGame(GameCode $game): array;
}
