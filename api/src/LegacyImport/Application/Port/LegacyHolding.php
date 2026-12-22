<?php

declare(strict_types=1);

namespace App\LegacyImport\Application\Port;

/**
 * A holding of the old site (table possessions), quantity always above zero.
 */
final readonly class LegacyHolding
{
    public function __construct(
        public string $setCode,
        public string $number,
        public string $rarity,
        public int $quantity,
    ) {
    }
}
