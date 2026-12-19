<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

use App\Catalog\Domain\Exception\SetNotFound;
use App\Catalog\Domain\Port\SetRepository;
use App\Catalog\Domain\SetId;
use App\Shared\Application\QueryHandler;

/**
 * In the order of the given ids, each set once; unknown or malformed ids are ignored.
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
        $summaries = [];
        foreach ($query->setIds as $value) {
            try {
                $id = SetId::fromString($value);
                $summaries[$id->toString()] ??= SetSummary::fromSet($this->sets->get($id));
            } catch (\InvalidArgumentException|SetNotFound) {
                continue;
            }
        }

        return array_values($summaries);
    }
}
