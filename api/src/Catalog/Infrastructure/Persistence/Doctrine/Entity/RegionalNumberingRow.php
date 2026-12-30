<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Persistence\Doctrine\Entity;

use App\Catalog\Domain\SetId;

/**
 * Table catalog_set_regional_numbering: the regional numbering of a set (prefix => regional number => number), as
 * JSONB. Written with SQL (DbalRegionalNumberingRepository); this class only describes the table to the schema tool.
 */
final readonly class RegionalNumberingRow
{
    /**
     * @param array<string, array<string, string>> $numbering
     */
    public function __construct(
        public SetId $setId,
        public array $numbering,
    ) {
    }
}
