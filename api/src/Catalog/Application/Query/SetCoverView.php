<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

/**
 * One printing shown on the cover of a set: its rarity, its card number and the stored image.
 */
final readonly class SetCoverView
{
    public function __construct(
        public string $printingId,
        public string $number,
        public string $rarity,
        public string $imageKey,
    ) {
    }
}
