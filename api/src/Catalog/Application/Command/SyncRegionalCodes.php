<?php

declare(strict_types=1);

namespace App\Catalog\Application\Command;

/** Reads the codes of a game's sets in other regions again (Yu-Gi-Oh!: LOB is LDD in French). */
final readonly class SyncRegionalCodes
{
    public function __construct(public string $game)
    {
    }
}
