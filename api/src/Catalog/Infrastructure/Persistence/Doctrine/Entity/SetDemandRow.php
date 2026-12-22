<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Persistence\Doctrine\Entity;

use App\Catalog\Domain\SetId;

/**
 * Table catalog_set_demand: who wants a set loaded. Written with SQL (DoctrineSetDemandRepository);
 * this class only describes the table to the schema tool. user_id has no foreign key: Identity is another context.
 */
final readonly class SetDemandRow
{
    public function __construct(
        public string $userId,
        public SetId $setId,
    ) {
    }
}
