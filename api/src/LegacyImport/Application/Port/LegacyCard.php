<?php

declare(strict_types=1);

namespace App\LegacyImport\Application\Port;

/**
 * A card of the old site (table cartes). An empty French name is read as null.
 */
final readonly class LegacyCard
{
    /**
     * @param list<string> $rarities rarity codes of Classeur (C, R, SR...)
     */
    public function __construct(
        public string $setCode,
        public string $number,
        public string $nameEn,
        public ?string $nameFr,
        public array $rarities,
    ) {
    }
}
