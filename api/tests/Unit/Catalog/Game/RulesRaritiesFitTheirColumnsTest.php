<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Game;

use App\Catalog\Domain\Port\GameRules;
use App\Catalog\Domain\Rarity;
use App\Catalog\Infrastructure\Game\Cyberpunk\CyberpunkRules;
use App\Catalog\Infrastructure\Game\Magic\MagicRules;
use App\Catalog\Infrastructure\Game\Pokemon\PokemonRules;
use App\Catalog\Infrastructure\Game\YuGiOh\YuGiOhRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The rarities of the rules are upserted at every synchronisation: a text over its column would fail the whole set. */
final class RulesRaritiesFitTheirColumnsTest extends TestCase
{
    /**
     * @return iterable<string, array{GameRules}>
     */
    public static function rules(): iterable
    {
        yield 'yugioh' => [new YuGiOhRules()];
        yield 'magic' => [new MagicRules()];
        yield 'pokemon' => [new PokemonRules()];
        yield 'cyberpunk' => [new CyberpunkRules()];
    }

    #[DataProvider('rules')]
    public function test_every_text_of_every_rarity_fits_its_column(GameRules $rules): void
    {
        self::assertNotSame([], $rules->rarities());
        foreach ($rules->rarities() as $rarity) {
            $code = $rarity->code->toString();
            self::assertLessThanOrEqual(Rarity::LABEL_MAX_LENGTH, mb_strlen($rarity->label), $code);
            self::assertLessThanOrEqual(Rarity::SHORT_LABEL_MAX_LENGTH, mb_strlen($rarity->shortLabel), $code);
            self::assertLessThanOrEqual(Rarity::QUICK_HINT_MAX_LENGTH, mb_strlen((string) $rarity->quickHint), $code);
        }
    }
}
