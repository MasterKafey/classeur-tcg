<?php

declare(strict_types=1);

namespace App\Collection\Application\Query;

use App\Catalog\Application\Query\FrenchEditionView;
use App\Catalog\Application\Query\GetFrenchEditions;
use App\Catalog\Application\Query\GetSetCardCounts;
use App\Collection\Domain\FollowedSet;
use App\Collection\Domain\Port\FollowedSetRepository;
use App\Collection\Domain\Port\HoldingRepository;
use App\Identity\Application\Query\GetCardLanguage;
use App\Shared\Application\QueryBus;
use App\Shared\Application\QueryHandler;

/**
 * One entry per followed set, by set identifier; the number of cards comes from the catalogue (0 while the
 * set is not synchronised). A user collecting French cards completes the French edition of a set that has its own
 * card list (46 cards for SDK): the cards absent from it count neither in the cards of the set nor in the cards held,
 * but their copies still count in the copies and duplicates.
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
        $editions = $this->frenchEditions($query->userId, $setIds);
        $owned = [] === $editions ? [] : $this->holdings->ownedCardIds($query->userId, array_keys($editions));

        return array_map(
            static function (string $setId) use ($cardCounts, $progress, $editions, $owned): SetProgressView {
                $edition = $editions[strtolower($setId)] ?? null;

                return new SetProgressView(
                    $setId,
                    null === $edition ? $cardCounts[$setId] ?? 0 : $edition->cardCount,
                    null === $edition
                        ? $progress[$setId]->ownedCards
                        : \count(array_filter($owned[strtolower($setId)] ?? [], $edition->has(...))),
                    $progress[$setId]->copies,
                    $progress[$setId]->duplicates,
                );
            },
            $setIds,
        );
    }

    /**
     * The French editions of the sets when the user collects French cards, by lower-case set id; none otherwise.
     *
     * @param list<string> $setIds
     *
     * @return array<string, FrenchEditionView>
     */
    private function frenchEditions(string $userId, array $setIds): array
    {
        if ('fr' !== $this->queries->ask(new GetCardLanguage($userId))) {
            return [];
        }

        /** @var array<string, FrenchEditionView> $editions */
        $editions = $this->queries->ask(new GetFrenchEditions($setIds));

        return array_change_key_case($editions, \CASE_LOWER);
    }
}
