<?php

declare(strict_types=1);

namespace App\Collection\Application\Query;

use App\Catalog\Application\Query\GetSetSummaries;
use App\Catalog\Application\Query\SetSummary;
use App\Collection\Domain\FollowedSet;
use App\Collection\Domain\Port\FollowedSetRepository;
use App\Shared\Application\QueryBus;
use App\Shared\Application\QueryHandler;

/**
 * By name ascending (ignoring case), then by code; a set Catalog no longer knows is left out.
 */
final readonly class ListFollowedSetsHandler implements QueryHandler
{
    public function __construct(
        private FollowedSetRepository $followed,
        private QueryBus $queries,
    ) {
    }

    /**
     * @return list<FollowedSetView>
     */
    public function __invoke(ListFollowedSets $query): array
    {
        $followed = $this->followed->listForUser($query->userId);
        /** @var list<SetSummary> $summaries */
        $summaries = $this->queries->ask(new GetSetSummaries(array_map(static fn (FollowedSet $set): string => $set->setId(), $followed)));
        $dates = [];
        foreach ($followed as $set) {
            $dates[$set->setId()] = $set->followedAt()->format(\DATE_ATOM);
        }

        usort($summaries, static fn (SetSummary $a, SetSummary $b): int => [mb_strtolower($a->name), $a->code] <=> [mb_strtolower($b->name), $b->code]);

        return array_map(static fn (SetSummary $summary): FollowedSetView => new FollowedSetView($summary, $dates[$summary->id]), $summaries);
    }
}
