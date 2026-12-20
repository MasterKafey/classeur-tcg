<?php

declare(strict_types=1);

namespace App\Catalog\Domain\QuickEntry;

/** The result of reading a quick-entry text: lines in text order, never merged, and the rejected pieces. */
final readonly class QuickEntryParse
{
    /**
     * @param list<QuickEntryLine>      $lines
     * @param list<QuickEntryRejection> $rejected
     */
    public function __construct(
        public array $lines,
        public array $rejected,
    ) {
    }
}
