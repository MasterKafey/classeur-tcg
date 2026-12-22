<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

use App\Catalog\Application\Identifiers;
use App\Catalog\Domain\Port\SetRepository;
use App\Shared\Application\QueryHandler;

/**
 * In the order of the given ids, each set once; unknown or malformed ids are ignored. One query for all the sets:
 * the list of followed sets (up to 300) is polled every few seconds.
 */
final readonly class GetSetSummariesHandler implements QueryHandler
{
    public function __construct(private SetRepository $sets)
    {
    }

    /**
     * @return list<SetSummary>
     */
    public function __invoke(GetSetSummaries $query): array
    {
        $ids = Identifiers::distinctSetIds($query->setIds);

        return array_map(SetSummary::fromSet(...), $this->sets->ofIds(array_values($ids)));
    }
}
