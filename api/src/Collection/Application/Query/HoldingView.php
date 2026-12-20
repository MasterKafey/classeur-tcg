<?php

declare(strict_types=1);

namespace App\Collection\Application\Query;

/**
 * How many copies of a printing, in one language, the user holds.
 */
final readonly class HoldingView
{
    public function __construct(
        public string $printingId,
        public string $language,
        public int $quantity,
    ) {
    }
}
