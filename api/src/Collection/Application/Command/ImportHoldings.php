<?php

declare(strict_types=1);

namespace App\Collection\Application\Command;

/**
 * Adds copies held elsewhere (the old site) to the user's collection, in one import batch. Answers an
 * ImportResult. Replaying it adds nothing: a line whose printing and language the user already imported is skipped.
 */
final readonly class ImportHoldings
{
    /**
     * @param list<array{printingId: string, language: string, quantity: int}> $lines quantities above 0
     */
    public function __construct(
        public string $userId,
        public array $lines,
    ) {
    }
}
