<?php

declare(strict_types=1);

namespace App\Tests\Catalog\InMemory;

use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Port\RarityRepository;
use App\Catalog\Domain\Rarity;

final class InMemoryRarityRepository implements RarityRepository
{
    /** @var array<string, Rarity> keyed by "<game>|<code>" */
    private array $rarities = [];

    #[\Override]
    public function upsertAll(GameCode $game, array $rarities): void
    {
        foreach ($rarities as $rarity) {
            $this->rarities[$game->toString().'|'.$rarity->code->toString()] = $rarity;
        }
    }

    #[\Override]
    public function ofGame(GameCode $game): array
    {
        $rarities = array_values(array_filter($this->rarities, static fn (Rarity $rarity): bool => $rarity->game->equals($game)));
        usort($rarities, static fn (Rarity $a, Rarity $b): int => [$a->sortOrder, $a->code->toString()] <=> [$b->sortOrder, $b->code->toString()]);

        return $rarities;
    }
}
