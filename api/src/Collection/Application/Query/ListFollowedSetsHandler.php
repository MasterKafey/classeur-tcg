<?php

declare(strict_types=1);

namespace App\Collection\Application\Query;

use App\Catalog\Application\Query\GetSetCovers;
use App\Catalog\Application\Query\GetSetSummaries;
use App\Catalog\Application\Query\SetCoverView;
use App\Catalog\Application\Query\SetSummary;
use App\Collection\Domain\FollowedSet;
use App\Collection\Domain\Port\FollowedSetRepository;
use App\Collection\Domain\Port\HoldingRepository;
use App\Shared\Application\QueryBus;
use App\Shared\Application\QueryHandler;

/**
 * By name ascending (ignoring case), then by code; a set Catalog no longer knows is left out.
 * Each set carries its cover, the printings the user holds first (one read of the holdings, one of the covers).
 */
final readonly class ListFollowedSetsHandler implements QueryHandler
{
    public function __construct(
        private FollowedSetRepository $followed,
        private HoldingRepository $holdings,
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
        if ([] === $summaries) {
            return [];
        }
        $setIds = array_map(static fn (SetSummary $summary): string => $summary->id, $summaries);
        // Only the holdings of the sets shown can influence a cover.
        $owned = array_keys(array_filter(
            $this->holdings->quantitiesByPrinting($query->userId, null),
            static fn (array $holding): bool => $holding['quantity'] > 0 && \in_array($holding['setId'], $setIds, true),
        ));
        /** @var array<string, list<SetCoverView>> $covers */
        $covers = $this->queries->ask(new GetSetCovers($setIds, $owned));
        $dates = [];
        foreach ($followed as $set) {
            $dates[$set->setId()] = $set->followedAt()->format(\DATE_ATOM);
        }

        usort($summaries, static fn (SetSummary $a, SetSummary $b): int => [mb_strtolower($a->name), $a->code] <=> [mb_strtolower($b->name), $b->code]);

        return array_map(static fn (SetSummary $summary): FollowedSetView => new FollowedSetView($summary, $dates[$summary->id], $covers[$summary->id] ?? []), $summaries);
    }
}
