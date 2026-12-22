<?php

declare(strict_types=1);

namespace App\Catalog\Application\Port;

use App\Catalog\Domain\Exception\GameNotFound;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Port\GameModule;

interface GameRegistry
{
    /** @return list<GameModule> */
    public function all(): array;

    /** @throws GameNotFound */
    public function get(GameCode $code): GameModule;
}
