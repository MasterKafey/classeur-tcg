<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

use App\Catalog\Application\Identifiers;
use App\Catalog\Application\Port\GameRegistry;
use App\Catalog\Domain\Port\SetRepository;
use App\Shared\Application\QueryHandler;

/**
 * A page of the sets matching the query, best matches first (see SetRepository::search()); a query shorter than
 * 2 characters lists all the sets of the game, most recent first.
 */
final readonly class SearchSetsHandler implements QueryHandler
{
    public const LIMIT = 25;

    public function __construct(
        private GameRegistry $games,
        private SetRepository $sets,
    ) {
    }

    /**
     * One set more than the page is read, to tell whether there is a next page.
     */
    public function __invoke(SearchSets $query): SetPage
    {
        $game = $this->games->get(Identifiers::gameCode($query->game))->code();

        $found = $this->sets->search($game, $query->q, self::LIMIT + 1, $query->offset);

        return new SetPage(
            array_map(SetSummary::fromSet(...), \array_slice($found, 0, self::LIMIT)),
            \count($found) > self::LIMIT,
        );
    }
}
