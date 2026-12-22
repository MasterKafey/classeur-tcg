<?php

declare(strict_types=1);

namespace App\Pricing\Application\Command;

final readonly class LinkSetToExpansion
{
    public function __construct(
        public string $setId,
        public int $expansionId,
    ) {
    }
}
