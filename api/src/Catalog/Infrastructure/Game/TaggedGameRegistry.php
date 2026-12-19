<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Game;

use App\Catalog\Application\Port\GameRegistry;
use App\Catalog\Domain\Exception\GameNotFound;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Port\GameModule;

final readonly class TaggedGameRegistry implements GameRegistry
{
    /** @param iterable<GameModule> $modules modules tagged app.game_module */
    public function __construct(private iterable $modules)
    {
    }

    public function all(): array
    {
        return array_values([...$this->modules]);
    }

    public function get(GameCode $code): GameModule
    {
        foreach ($this->modules as $module) {
            if ($module->code()->equals($code)) {
                return $module;
            }
        }

        throw new GameNotFound();
    }
}
