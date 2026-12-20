<?php

declare(strict_types=1);

namespace App\Collection\Domain;

/**
 * What a user holds of one set, all printings and languages together:
 * - ownedCards: distinct cards held in at least one copy;
 * - copies: the sum of the quantities;
 * - duplicates: the sum, card by card, of max(copies of the card - 1, 0).
 */
final readonly class SetProgress
{
    public function __construct(
        public string $setId,
        public int $ownedCards,
        public int $copies,
        public int $duplicates,
    ) {
    }
}
