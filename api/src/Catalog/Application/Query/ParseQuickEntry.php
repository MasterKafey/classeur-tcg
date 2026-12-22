<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

/**
 * Reads a quick-entry text against the cards of a set. Reading only: nothing is recorded.
 */
final readonly class ParseQuickEntry
{
    public function __construct(
        public string $setId,
        public string $text,
    ) {
    }
}
