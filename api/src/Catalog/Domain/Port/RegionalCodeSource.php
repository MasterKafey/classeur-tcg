<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Port;

use App\Catalog\Domain\Exception\CatalogSourceUnavailable;

/**
 * Where the codes and numbers of a game's sets in other regions come from (Yu-Gi-Oh!: Yugipedia).
 */
interface RegionalCodeSource
{
    /**
     * Looks the sets up by code and name. A set the source cannot match with certainty is left out: no guess.
     *
     * @param array<string, string> $sets name by set code
     *
     * @return array<string, RegionalSetCodes> by set code, only the sets found
     *
     * @throws CatalogSourceUnavailable
     */
    public function find(array $sets): array;
}
