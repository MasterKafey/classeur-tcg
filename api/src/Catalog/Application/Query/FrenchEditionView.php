<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

/**
 * The French edition of a set (its own card list, "DDK" for SDK): the French number of each of its cards, as printed
 * after the code ("F012"). A card of the set missing here is absent from the French edition. Display data only.
 */
final readonly class FrenchEditionView
{
    public int $cardCount;

    /**
     * @param array<string, string> $numbers card id => French number
     */
    public function __construct(
        /** The French code of the set, without the language letter ("DDK"). */
        public string $code,
        public array $numbers,
    ) {
        $this->cardCount = \count($numbers);
    }

    public function has(string $cardId): bool
    {
        return isset($this->numbers[$cardId]);
    }
}
