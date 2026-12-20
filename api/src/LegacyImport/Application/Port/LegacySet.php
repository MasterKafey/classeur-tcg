<?php

declare(strict_types=1);

namespace App\LegacyImport\Application\Port;

/**
 * A set of the old site (table extensions).
 */
final readonly class LegacySet
{
    public function __construct(
        public string $code,
        public string $name,
        public string $language,
        public ?int $cardmarketExpansionId,
    ) {
    }
}
