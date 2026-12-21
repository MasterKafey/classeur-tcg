<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

use App\Catalog\Application\Identifiers;
use App\Catalog\Application\Port\GameRegistry;
use App\Catalog\Domain\Port\SetRepository;
use App\Shared\Application\QueryHandler;

/**
 * Without a query: the sets followed by someone or enabled by an administrator. With one: any set matching its code or
 * name, whatever its status. Newest release first, at most 50.
 */
final readonly class ListAdminSetsHandler implements QueryHandler
{
    public const LIMIT = 50;

    public function __construct(
        private GameRegistry $games,
        private SetRepository $sets,
    ) {
    }

    /**
     * @return list<AdminSetView>
     */
    public function __invoke(ListAdminSets $query): array
    {
        $game = $this->games->get(Identifiers::gameCode($query->game))->code();

        return array_map(
            static fn (array $row): AdminSetView => AdminSetView::fromSet($row['set'], $row['followers']),
            $this->sets->adminList($game, trim($query->q ?? ''), self::LIMIT),
        );
    }
}
