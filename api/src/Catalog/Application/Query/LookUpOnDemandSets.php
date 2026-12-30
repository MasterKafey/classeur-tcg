<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

/**
 * The sets an on-demand source of $game offers for what a user typed (Yu-Gi-Oh!: a code or a Yugipedia page).
 */
final readonly class LookUpOnDemandSets
{
    public function __construct(
        public string $game,
        public string $query,
    ) {
    }
}
