<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

use App\Catalog\Application\Port\GameRegistry;
use App\Catalog\Domain\Port\GameModule;
use App\Shared\Application\QueryHandler;

final readonly class ListGamesHandler implements QueryHandler
{
    public function __construct(private GameRegistry $games)
    {
    }

    /**
     * @return list<array{code: string, name: string}>
     */
    public function __invoke(ListGames $query): array
    {
        return array_map(
            static fn (GameModule $module): array => ['code' => $module->code()->toString(), 'name' => $module->name()],
            $this->games->all(),
        );
    }
}
