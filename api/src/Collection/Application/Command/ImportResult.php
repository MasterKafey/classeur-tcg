<?php

declare(strict_types=1);

namespace App\Collection\Application\Command;

/**
 * Lines of an import: those added to the collection, and those skipped because their printing and language were
 * already imported for the user.
 */
final readonly class ImportResult
{
    public function __construct(
        public int $imported,
        public int $skippedAlreadyImported,
    ) {
    }
}
