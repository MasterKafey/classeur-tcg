<?php

declare(strict_types=1);

namespace App\Collection\Application\Command;

/**
 * Adds or removes copies of one printing in one language (delta from -999 to 999, never 0), in one batch.
 */
final readonly class AdjustHolding
{
    public const MAX_DELTA = 999;

    public function __construct(
        public string $userId,
        public string $printingId,
        public string $language,
        public int $delta,
        public string $clientRequestId,
    ) {
    }
}
