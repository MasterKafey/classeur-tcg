<?php

declare(strict_types=1);

namespace App\Catalog\Application\Command;

/**
 * Adds to the catalogue of $game the set an on-demand source found under $reference (see LookUpOnDemandSets).
 */
final readonly class AddOnDemandSet
{
    public function __construct(
        public string $game,
        public string $reference,
        /** The user adding it; null from the command line. */
        public ?string $addedBy = null,
    ) {
    }
}
