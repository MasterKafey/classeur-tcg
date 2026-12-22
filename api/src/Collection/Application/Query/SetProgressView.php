<?php

declare(strict_types=1);

namespace App\Collection\Application\Query;

/**
 * What the user holds of a followed set (see SetProgress), with the number of cards the set has.
 */
final readonly class SetProgressView
{
    public function __construct(
        public string $setId,
        public int $cardCount,
        public int $ownedCards,
        public int $copies,
        public int $duplicates,
    ) {
    }
}
