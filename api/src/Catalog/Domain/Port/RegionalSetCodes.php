<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Port;

use App\Catalog\Domain\RegionalCodes;
use App\Catalog\Domain\RegionalNumbering;

/** What a regional code source knows of one set: its codes in other regions and their verified numbering. */
final readonly class RegionalSetCodes
{
    public function __construct(
        public RegionalCodes $codes,
        public RegionalNumbering $numbering,
    ) {
    }
}
