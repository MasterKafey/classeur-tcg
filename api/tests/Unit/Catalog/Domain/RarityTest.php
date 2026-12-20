<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Domain;

use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Rarity;
use App\Catalog\Domain\RarityCode;
use PHPUnit\Framework\TestCase;

final class RarityTest extends TestCase
{
    public function test_an_unknown_rarity_is_labelled_by_the_source_and_comes_last(): void
    {
        $game = GameCode::fromString('yugioh');
        $code = RarityCode::fromString('X-mosaic-rare');

        self::assertEquals(new Rarity($game, $code, 'Mosaic Rare', 'Mosaic Rare', 900, false, '', '', null), Rarity::unknown($game, $code, ' Mosaic Rare '));
    }

    public function test_an_unknown_rarity_without_label_is_labelled_by_its_code(): void
    {
        $game = GameCode::fromString('yugioh');
        $code = RarityCode::fromString('X-odd');

        self::assertEquals(new Rarity($game, $code, 'X-odd', 'X-odd', 900, false, '', '', null), Rarity::unknown($game, $code, null));
        self::assertSame('X-odd', Rarity::unknown($game, $code, '   ')->label);
    }

    public function test_long_labels_are_cut_to_the_stored_bounds(): void
    {
        $game = GameCode::fromString('yugioh');
        $code = RarityCode::fromString('X-long');

        $rarity = Rarity::unknown($game, $code, 'Duel Terminal Normal Parallel Rare');
        self::assertSame('Duel Terminal Normal Parallel Rare', $rarity->label);
        self::assertSame('Duel Terminal No', $rarity->shortLabel);

        $rarity = Rarity::unknown($game, $code, 'Premium Gold Rare');
        self::assertSame('Premium Gold Rar', $rarity->shortLabel);

        $rarity = Rarity::unknown($game, $code, 'Ultra Rare (Pharaoh)');
        self::assertSame('Ultra Rare (Phar', $rarity->shortLabel);

        $rarity = Rarity::unknown($game, $code, 'Rare Secrète Écrasée Très Longue');
        self::assertSame('Rare Secrète Écr', $rarity->shortLabel, 'cut in characters, not bytes');

        $long = str_repeat('é', 85);
        $rarity = Rarity::unknown($game, $code, $long);
        self::assertSame(str_repeat('é', Rarity::LABEL_MAX_LENGTH), $rarity->label);
    }

    public function test_a_short_label_is_not_left_with_a_trailing_space(): void
    {
        $rarity = Rarity::unknown(GameCode::fromString('yugioh'), RarityCode::fromString('X-x'), 'Ultra Parallel  Rare');

        self::assertSame('Ultra Parallel', $rarity->shortLabel);
    }
}
