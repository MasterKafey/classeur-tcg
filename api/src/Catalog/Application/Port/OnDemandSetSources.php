<?php

declare(strict_types=1);

namespace App\Catalog\Application\Port;

use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Port\OnDemandSetSource;
use App\Catalog\Domain\SetOrigin;

/**
 * The on-demand set sources of each game (Yu-Gi-Oh!: Yugipedia); most games have none.
 */
interface OnDemandSetSources
{
    /** The source a user may add sets of the game from; null when the game has none. */
    public function forGame(GameCode $game): ?OnDemandSetSource;

    /** The source the sets of the game added from $origin come from; null when there is none (any more). */
    public function of(GameCode $game, SetOrigin $origin): ?OnDemandSetSource;
}
