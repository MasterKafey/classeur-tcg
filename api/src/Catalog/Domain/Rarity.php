<?php

declare(strict_types=1);

namespace App\Catalog\Domain;

/**
 * A rarity of one game. Reference data, refreshed from the game's rules at each synchronisation.
 */
final readonly class Rarity
{
    /**
     * @param string $quickAliases regular expression matched against quick-entry text
     */
    public function __construct(
        public GameCode $game,
        public RarityCode $code,
        public string $label,
        public string $shortLabel,
        public int $sortOrder,
        public bool $prestige,
        public string $quickAliases,
        public string $ebayKeyword,
    ) {
    }
}
