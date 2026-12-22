<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Infrastructure\Game\YuGiOh;

use App\Catalog\Infrastructure\Game\YuGiOh\YugipediaRarity;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class YugipediaRarityTest extends TestCase
{
    /** @return iterable<string, array{string, string, bool}> */
    public static function mapping(): iterable
    {
        yield 'C' => ['C', 'C', false];
        yield 'R' => ['R', 'R', false];
        yield 'SR' => ['SR', 'SR', false];
        yield 'UR' => ['UR', 'UR', false];
        yield 'EA' => ['EA', 'UR', true];
        yield 'UTR' => ['UTR', 'UtR', false];
        yield 'SCR' => ['SCR', 'ScR', false];
        yield 'GR' => ['GR', 'GR', false];
        yield 'PRSR' => ['PRSR', 'PScR', false];
        yield 'PSCR' => ['PSCR', 'PlScR', false];
        yield 'QCSR' => ['QCSR', 'QCScR', false];
        yield 'CR' => ['CR', 'CR', false];
        yield 'STR' => ['STR', 'StR', false];
        yield 'GMR' => ['GMR', 'GMR', false];
    }

    #[DataProvider('mapping')]
    public function test_maps_a_classeur_code_to_its_yugipedia_rarity(string $code, string $rarity, bool $extendedArt): void
    {
        self::assertSame(['rarity' => $rarity, 'extendedArt' => $extendedArt], YugipediaRarity::forCode($code));
    }

    public function test_unknown_or_generated_codes_have_no_yugipedia_rarity(): void
    {
        self::assertNull(YugipediaRarity::forCode('X-mosaic-rare'));
        self::assertNull(YugipediaRarity::forCode('ur'));
        self::assertNull(YugipediaRarity::forCode(''));
    }
}
