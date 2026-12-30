<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

use App\Catalog\Domain\Port\SetRepository;
use App\Shared\Application\QueryHandler;

final readonly class ListPricedSetsHandler implements QueryHandler
{
    public function __construct(private SetRepository $sets)
    {
    }

    /**
     * @return list<PricedSetView> the followed sets whose content is ready, of one game or of all
     */
    public function __invoke(ListPricedSets $query): array
    {
        $views = [];
        foreach ($this->sets->ofIds($this->sets->trackedReadySetIds()) as $set) {
            if (null !== $query->game && $set->game()->toString() !== $query->game) {
                continue;
            }
            $views[] = new PricedSetView($set->id()->toString(), $set->game()->toString(), $set->code(), $set->region());
        }

        return $views;
    }
}
