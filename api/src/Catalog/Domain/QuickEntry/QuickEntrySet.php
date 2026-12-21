<?php

declare(strict_types=1);

namespace App\Catalog\Domain\QuickEntry;

use App\Catalog\Domain\Finish;
use App\Catalog\Domain\Rarity;
use App\Catalog\Domain\RarityCode;

/** What a quick entry is read against: the versions of each card number of a set and the rarities of its game. */
final readonly class QuickEntrySet
{
    /**
     * @param array<string, list<RarityCode>>            $raritiesByNumber versions of each number, sorted by rarity order
     * @param list<Rarity>                               $rarities         rarities of the game, in any order
     * @param array<string, array<string, list<Finish>>> $finishesByNumber finishes of each version, by number then rarity code: normal, foil, etched
     */
    public function __construct(
        private array $raritiesByNumber,
        public array $rarities,
        private array $finishesByNumber = [],
    ) {
    }

    public function hasNumber(string $number): bool
    {
        return \array_key_exists($number, $this->raritiesByNumber);
    }

    /** The set's own spelling of a number typed in any case ("clb-662" -> "CLB-662"), null when the set has none. */
    public function numberMatching(string $typed): ?string
    {
        if ($this->hasNumber($typed)) {
            return $typed;
        }
        $lower = mb_strtolower($typed);
        foreach (array_keys($this->raritiesByNumber) as $number) {
            if (mb_strtolower((string) $number) === $lower) {
                return (string) $number;
            }
        }

        return null;
    }

    /** @return list<RarityCode> the versions of the number, the most common first; none for an unknown number */
    public function raritiesOf(string $number): array
    {
        return $this->raritiesByNumber[$number] ?? [];
    }

    /** @return list<Finish> the finishes of one version, normal first; none for an unknown version */
    public function finishesOf(string $number, RarityCode $rarity): array
    {
        return $this->finishesByNumber[$number][$rarity->toString()] ?? [];
    }
}
