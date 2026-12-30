<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Game;

use App\Catalog\Application\Port\OnDemandSetSources;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Port\OnDemandSetSource;
use App\Catalog\Domain\SetOrigin;

/**
 * The on-demand set source of each game that has one, as wired in services.yaml (Yu-Gi-Oh!: Yugipedia).
 */
final readonly class GameOnDemandSetSources implements OnDemandSetSources
{
    /**
     * @param array<string, OnDemandSetSource> $byGame game code => source
     */
    public function __construct(private array $byGame)
    {
    }

    public function forGame(GameCode $game): ?OnDemandSetSource
    {
        return $this->byGame[$game->toString()] ?? null;
    }

    public function of(GameCode $game, SetOrigin $origin): ?OnDemandSetSource
    {
        $source = $this->forGame($game);

        return null !== $source && $origin === $source->origin() ? $source : null;
    }
}
