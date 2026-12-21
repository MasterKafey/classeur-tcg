<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

/**
 * What a quick-entry text says, in text order and never merged: the recognised versions of cards and the
 * pieces that were not recognised.
 *
 * @phpstan-type ResultLine array{printingId: string, cardId: string, number: string, rarityCode: string, rarityShortLabel: string, quantity: int, finish: string, cardNames: array<string, string>}
 * @phpstan-type ResultRejection array{token: string, reason: string}
 */
final readonly class QuickEntryResult
{
    /**
     * @param list<ResultLine>      $lines
     * @param list<ResultRejection> $rejected
     */
    public function __construct(
        public array $lines,
        public array $rejected,
    ) {
    }
}
