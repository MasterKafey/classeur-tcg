<?php

declare(strict_types=1);

namespace App\Collection\Application\Query;

use App\Catalog\Application\Query\GetSetCardCounts;
use App\Collection\Domain\FollowedSet;
use App\Collection\Domain\Port\FollowedSetRepository;
use App\Collection\Domain\Port\HoldingRepository;
use App\Shared\Application\QueryBus;
use App\Shared\Application\QueryHandler;

/**
 * One entry per followed set, by set identifier; the number of cards comes from the catalogue (0 while the
 * set is not synchronised).
 */
final readonly class GetProgressHandler implements QueryHandler
{
    public function __construct(
        private FollowedSetRepository $followed,
        private HoldingRepository $holdings,
        private QueryBus $queries,
    ) {
    }

    /**
     * @return list<SetProgressView>
     */
    public function __invoke(GetProgress $query): array
    {
        $setIds = array_map(static fn (FollowedSet $set): string => $set->setId(), $this->followed->listForUser($query->userId));
        if ([] === $setIds) {
            return [];
        }
        sort($setIds);

        $progress = $this->holdings->progress($query->userId, $setIds);
        /** @var array<string, int> $cardCounts */
        $cardCounts = $this->queries->ask(new GetSetCardCounts($setIds));

        return array_map(
            static fn (string $setId): SetProgressView => new SetProgressView(
                $setId,
                $cardCounts[$setId] ?? 0,
                $progress[$setId]->ownedCards,
                $progress[$setId]->copies,
                $progress[$setId]->duplicates,
            ),
            $setIds,
        );
    }
}
