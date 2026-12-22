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
            $key = $game->toString().'|'.$rarity->code->toString();
            $known = $this->rarities[$key] ?? null;
            // Same rule as the database: a generated rarity without a label of the source keeps the label it had.
            if (null !== $known && str_starts_with($rarity->code->toString(), 'X-') && $rarity->label === $rarity->code->toString()) {
                $rarity = new Rarity($rarity->game, $rarity->code, $known->label, $known->shortLabel, $rarity->sortOrder, $rarity->prestige, $rarity->quickAliases, $rarity->ebayKeyword, $rarity->quickHint);
            }
            $this->rarities[$key] = $rarity;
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
