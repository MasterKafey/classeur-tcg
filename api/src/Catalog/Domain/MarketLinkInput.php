<?php

declare(strict_types=1);

namespace App\Catalog\Domain;

/**
 * What a game's rules need to build the links to the marketplaces for one printing.
 */
final readonly class MarketLinkInput
{
    /** The languages the links are offered in. */
    public const LANGUAGES = ['fr', 'en', 'de', 'it', 'es', 'pt'];

    public function __construct(
        public string $setCode,
        public string $number,
        public string $englishName,
        public string $language,
        public Rarity $rarity,
    ) {
    }
}
