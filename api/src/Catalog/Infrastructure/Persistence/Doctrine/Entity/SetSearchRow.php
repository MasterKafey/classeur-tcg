<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Persistence\Doctrine\Entity;

use App\Catalog\Domain\SetId;

/**
 * Table catalog_set_search: the normalised name, code and regional codes of each set, kept up to date by DoctrineSetRepository::save()
 * (see SearchText). It is a search concern, so the Set aggregate does not carry it; this class only describes
 * the table to the schema tool.
 */
final readonly class SetSearchRow
{
    public function __construct(
        public SetId $setId,
        public string $normalizedName,
        public string $normalizedCode,
        /** The keys of its regional codes, each between spaces (" ldd ldb "); empty without any. */
        public string $normalizedAliases,
    ) {
    }
}
