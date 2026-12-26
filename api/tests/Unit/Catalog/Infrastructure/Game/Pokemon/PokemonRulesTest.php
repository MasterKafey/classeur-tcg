<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Infrastructure\Game\Pokemon;

use App\Catalog\Domain\MarketLinkInput;
use App\Catalog\Domain\Rarity;
use App\Catalog\Infrastructure\Game\Pokemon\PokemonRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PokemonRulesTest extends TestCase
{
    public function test_the_rarities(): void
    {
        $rows = array_map(static fn (Rarity $r): array => [
            $r->game->toString(), $r->code->toString(), $r->label, $r->shortLabel, $r->sortOrder, $r->prestige, $r->quickAliases, $r->ebayKeyword, $r->quickHint,
        ], (new PokemonRules())->rarities());

        self::assertSame([
            ['pokemon', 'C', 'Commune', 'C', 10, false, '', '', null],
            ['pokemon', 'U', 'Peu commune', 'U', 20, false, '', '', null],
            ['pokemon', 'R', 'Rare', 'R', 30, false, '', '', null],
            ['pokemon', 'RH', 'Holo rare', 'RH', 35, false, '', '', null],
            ['pokemon', 'ACE', 'ACE SPEC', 'ACE', 40, false, '', '', null],
            ['pokemon', 'RR', 'Double rare', 'RR', 50, false, '', '', null],
            ['pokemon', 'UR', 'Ultra rare', 'UR', 60, false, '', '', null],
            ['pokemon', 'IR', 'Illustration rare', 'IR', 70, true, '', '', null],
            ['pokemon', 'SSR', 'Shiny rare', 'SSR', 75, false, '', '', null],
            ['pokemon', 'SIR', 'Illustration spéciale rare', 'SIR', 80, true, '', '', null],
            ['pokemon', 'SR', 'Shiny ultra rare', 'SR', 85, true, '', '', null],
            ['pokemon', 'HR', 'Hyper rare', 'HR', 90, true, '', '', null],
            ['pokemon', 'BWR', 'Black White Rare', 'BWR', 95, true, '', '', null],
        ], $rows);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function sourceRarities(): iterable
    {
        yield 'Commune' => ['Commune', 'C'];
        yield 'Common' => ['Common', 'C'];
        yield 'Peu Commune' => ['Peu Commune', 'U'];
        yield 'Uncommon' => ['Uncommon', 'U'];
        yield 'peu commune' => ['peu commune', 'U'];
        yield 'Rare' => ['Rare', 'R'];
        yield 'Holo Rare' => ['Holo Rare', 'RH'];
        yield 'Rare Holo' => ['Rare Holo', 'RH'];
        yield 'ACE SPEC Rare' => ['ACE SPEC Rare', 'ACE'];
        yield 'Double rare' => ['Double rare', 'RR'];
        yield 'Double Rare' => ['Double Rare', 'RR'];
        yield 'Ultra rare' => ['Ultra rare', 'UR'];
        yield 'Illustration rare' => ['Illustration rare', 'IR'];
        yield 'Illustration Rare' => ['Illustration Rare', 'IR'];
        yield 'Shiny rare' => ['Shiny rare', 'SSR'];
        yield 'Illustration spéciale rare' => ['Illustration spéciale rare', 'SIR'];
        yield 'Special Illustration Rare' => ['Special Illustration Rare', 'SIR'];
        yield 'Shiny ultra rare' => ['Shiny ultra rare', 'SR'];
        yield 'Hyper rare' => ['Hyper rare', 'HR'];
        yield 'Hyper Rare' => ['Hyper Rare', 'HR'];
        yield 'Black White Rare' => ['Black White Rare', 'BWR'];
    }

    #[DataProvider('sourceRarities')]
    public function test_source_rarity_labels(string $label, string $code): void
    {
        self::assertSame($code, (new PokemonRules())->rarityCodeFor($label)?->toString());
    }

    public function test_an_unknown_label_gets_a_generated_code(): void
    {
        $code = (new PokemonRules())->rarityCodeFor('Rare Holo VMAX')?->toString();

        self::assertNotNull($code);
        self::assertNotContains($code, array_map(static fn (Rarity $r): string => $r->code->toString(), (new PokemonRules())->rarities()));
    }

    public function test_an_empty_label_gives_null(): void
    {
        self::assertNull((new PokemonRules())->rarityCodeFor(''));
    }

    public function test_the_default_rarity_is_common(): void
    {
        self::assertSame('C', (new PokemonRules())->defaultRarity()->toString());
    }

    public function test_the_numbers_are_kept_as_is(): void
    {
        self::assertSame('TG01', (new PokemonRules())->numberFromSourceCode('TG01'));
    }

    public function test_the_attributes_keep_the_known_keys(): void
    {
        self::assertSame(
            ['category' => 'Pokémon', 'hp' => 60],
            (new PokemonRules())->attributesFrom(['category' => 'Pokémon', 'hp' => 60, 'other' => 'x', 'stage' => null]),
        );
    }

    public function test_market_links(): void
    {
        $rules = new PokemonRules();
        $links = $rules->marketLinks(new MarketLinkInput('pkd', '025', 'Pikachu', 'fr', $rules->rarities()[0]));

        self::assertSame('https://www.cardmarket.com/fr/Pokemon/Products/Search?searchString=Pikachu', $links->cardmarketUrl);
        self::assertSame('https://www.ebay.fr/sch/i.html?LH_Sold=1&LH_Complete=1&_nkw=Pikachu%20PKD%20025', $links->ebayUrl);
    }
}
