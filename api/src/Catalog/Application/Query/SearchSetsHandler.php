<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

use App\Catalog\Application\Identifiers;
use App\Catalog\Application\Port\GameRegistry;
use App\Catalog\Domain\Port\SetRepository;
use App\Shared\Application\QueryHandler;

/**
 * Best matches first (exact code, then name starting with q, then name containing q or code starting with q);
 * a query shorter than 2 characters gives the most recent sets.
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
     * @return list<SetSummary>
     */
    public function __invoke(SearchSets $query): array
    {
        $game = $this->games->get(Identifiers::gameCode($query->game))->code();

        return array_map(SetSummary::fromSet(...), $this->sets->search($game, $query->q, self::LIMIT));
    }
}
