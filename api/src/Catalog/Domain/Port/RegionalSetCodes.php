<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Port;

use App\Catalog\Domain\RegionalCodes;
use App\Catalog\Domain\RegionalNumbering;

/**
 * What a regional code source knows of one set: its codes in other regions and their verified numbering, and the
 * regional cards it could not match with one of the set's cards (reported, never guessed).
 */
final readonly class RegionalSetCodes
{
    /**
     * @param array<string, list<string>> $unmatched regional prefix => printed code and name of each card left unmapped
     */
    public function __construct(
        public RegionalCodes $codes,
        public RegionalNumbering $numbering,
        public array $unmatched = [],
    ) {
    }
}
