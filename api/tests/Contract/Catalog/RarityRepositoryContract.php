<?php

declare(strict_types=1);

namespace App\Tests\Contract\Catalog;

use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Port\RarityRepository;
use App\Catalog\Domain\Rarity;
use App\Catalog\Domain\RarityCode;

/**
 * Behaviour every RarityRepository implementation must honour (in-memory and Doctrine alike).
 */
trait RarityRepositoryContract
{
    abstract protected function rarityRepository(): RarityRepository;

    private function rarity(string $game, string $code, string $label, int $order, bool $prestige = false, ?string $quickHint = null): Rarity
    {
        return new Rarity(GameCode::fromString($game), RarityCode::fromString($code), $label, $code, $order, $prestige, '^'.$code.'$', strtolower($label), $quickHint);
    }

    public function test_upsert_all_inserts_then_updates_by_game_and_code_and_sorts(): void
    {
        $repository = $this->rarityRepository();
        $game = GameCode::fromString('yugioh');

        $repository->upsertAll($game, [
            $this->rarity('yugioh', 'SR', 'Super Rare', 30),
            $this->rarity('yugioh', 'C', 'Common', 10, quickHint: 'c'),
        ]);
        $repository->upsertAll($game, [
            $this->rarity('yugioh', 'SR', 'Super Rare (maj)', 40, true, 'super'),
            $this->rarity('yugioh', 'UR', 'Ultra Rare', 50, true),
        ]);
        $repository->upsertAll(GameCode::fromString('magic'), [$this->rarity('magic', 'C', 'Magic common', 1)]);

        $rarities = $repository->ofGame($game);

        self::assertSame(['C', 'SR', 'UR'], array_map(static fn (Rarity $rarity): string => $rarity->code->toString(), $rarities));
        self::assertSame('Super Rare (maj)', $rarities[1]->label);
        self::assertSame(40, $rarities[1]->sortOrder);
        self::assertTrue($rarities[1]->prestige);
        self::assertSame('^SR$', $rarities[1]->quickAliases);
        self::assertSame('super rare (maj)', $rarities[1]->ebayKeyword);
        self::assertSame('SR', $rarities[1]->shortLabel);
        self::assertSame('super', $rarities[1]->quickHint);
        self::assertSame('c', $rarities[0]->quickHint);
        self::assertNull($rarities[2]->quickHint);
        self::assertFalse($rarities[0]->prestige);
        self::assertSame('Magic common', $repository->ofGame(GameCode::fromString('magic'))[0]->label);
    }
}
