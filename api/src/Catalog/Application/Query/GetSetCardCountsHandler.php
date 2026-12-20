<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

use App\Catalog\Domain\Port\CardRepository;
use App\Catalog\Domain\SetId;
use App\Shared\Application\QueryHandler;

/**
 * The number of synchronised cards of each set, 0 for a set without any or unknown; malformed ids are ignored.
 */
final readonly class GetSetCardCountsHandler implements QueryHandler
{
    public function __construct(private CardRepository $cards)
    {
    }

    /**
     * @return array<string, int> set id => number of cards
     */
    public function __invoke(GetSetCardCounts $query): array
    {
        $ids = [];
        foreach ($query->setIds as $value) {
            try {
                $id = SetId::fromString($value);
            } catch (\InvalidArgumentException) {
                continue;
            }
            $ids[$id->toString()] = $id;
        }

        $counts = $this->cards->countBySets(array_values($ids));
        $result = [];
        foreach (array_keys($ids) as $id) {
            $result[$id] = $counts[$id] ?? 0;
        }

        return $result;
    }
}
