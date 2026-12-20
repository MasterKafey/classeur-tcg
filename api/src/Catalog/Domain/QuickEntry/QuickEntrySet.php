<?php

declare(strict_types=1);

namespace App\Catalog\Domain\QuickEntry;

use App\Catalog\Domain\Rarity;
use App\Catalog\Domain\RarityCode;

/** What a quick entry is read against: the versions of each card number of a set and the rarities of its game. */
final readonly class QuickEntrySet
{
    /**
     * @param array<string, list<RarityCode>> $raritiesByNumber versions of each number, sorted by rarity order
     * @param list<Rarity>                    $rarities         rarities of the game, in any order
     */
    public function __construct(
        private array $raritiesByNumber,
        public array $rarities,
    ) {
    }

    public function hasNumber(string $number): bool
    {
        return \array_key_exists($number, $this->raritiesByNumber);
    }

    /** @return list<RarityCode> the versions of the number, the most common first; none for an unknown number */
    public function raritiesOf(string $number): array
    {
        return $this->raritiesByNumber[$number] ?? [];
    }
}
