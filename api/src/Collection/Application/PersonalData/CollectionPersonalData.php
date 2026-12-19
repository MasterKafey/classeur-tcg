<?php

declare(strict_types=1);

namespace App\Collection\Application\PersonalData;

use App\Catalog\Application\Query\GetSetSummaries;
use App\Catalog\Application\Query\SetSummary;
use App\Collection\Domain\FollowedSet;
use App\Collection\Domain\Port\FollowedSetRepository;
use App\Shared\Application\PersonalData\PersonalDataContributor;
use App\Shared\Application\QueryBus;

final readonly class CollectionPersonalData implements PersonalDataContributor
{
    public function __construct(
        private FollowedSetRepository $followed,
        private QueryBus $queries,
    ) {
    }

    public function key(): string
    {
        return 'collection';
    }

    public function export(string $userId): array
    {
        $followed = $this->followed->listForUser($userId);
        /** @var list<SetSummary> $summaries */
        $summaries = [] === $followed
            ? []
            : $this->queries->ask(new GetSetSummaries(array_map(static fn (FollowedSet $set): string => $set->setId(), $followed)));
        // The same order as the list of followed sets: name (case-insensitive), then code.
        usort($summaries, static fn (SetSummary $a, SetSummary $b): int => [mb_strtolower($a->name), $a->code] <=> [mb_strtolower($b->name), $b->code]);

        return [
            'followedSets' => array_map(
                static fn (SetSummary $summary): array => ['game' => $summary->game, 'code' => $summary->code, 'name' => $summary->name],
                $summaries,
            ),
        ];
    }
}
