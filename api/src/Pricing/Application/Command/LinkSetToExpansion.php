<?php

declare(strict_types=1);

namespace App\Pricing\Application\Command;

final readonly class LinkSetToExpansion
{
    /**
     * @param string|null $edition a separate edition declared by the game's pricing module; null for the main group
     */
    public function __construct(
        public string $setId,
        public int $expansionId,
        public ?string $edition = null,
    ) {
    }
}
