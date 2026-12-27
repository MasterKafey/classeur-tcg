<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

use App\Catalog\Application\Identifiers;
use App\Catalog\Application\Port\SetCoverReader;
use App\Shared\Application\QueryHandler;

/**
 * The cover of each ready set, by set id; unknown or malformed ids are ignored. One query for all the sets.
 */
final readonly class GetSetCoversHandler implements QueryHandler
{
    public function __construct(private SetCoverReader $covers)
    {
    }

    /**
     * @return array<string, list<SetCoverView>>
     */
    public function __invoke(GetSetCovers $query): array
    {
        $setIds = array_keys(Identifiers::distinctSetIds($query->setIds));
        if ([] === $setIds) {
            return [];
        }

        return $this->covers->covers($setIds, array_keys(Identifiers::distinctPrintingIds($query->ownedPrintingIds)));
    }
}
