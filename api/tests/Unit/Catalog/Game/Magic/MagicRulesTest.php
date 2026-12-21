<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Game\Magic;

use App\Catalog\Domain\Rarity;
use App\Catalog\Domain\RarityCode;
use App\Catalog\Infrastructure\Game\Magic\MagicRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MagicRulesTest extends TestCase
{
    public function test_the_rarities(): void
    {
        $rows = array_map(static fn (Rarity $r): array => [
            $r->game->toString(), $r->code->toString(), $r->label, $r->shortLabel, $r->sortOrder, $r->prestige, $r->quickAliases, $r->ebayKeyword, $r->quickHint,
        ], (new MagicRules())->rarities());

        self::assertSame([
            ['magic', 'C', 'Commune', 'C', 10, false, '', '', null],
            ['magic', 'U', 'Peu commune', 'U', 20, false, '', '', null],
            ['magic', 'R', 'Rare', 'R', 30, false, '', '', null],
            ['magic', 'M', 'Mythique', 'M', 40, true, '', '', null],
            ['magic', 'S', 'Spéciale', 'S', 50, true, '', '', null],
            ['magic', 'B', 'Bonus', 'B', 60, true, '', '', null],
        ], $rows);
    }

    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function sourceRarities(): iterable
    {
        yield 'common' => ['common', 'C'];
        yield 'uncommon' => ['uncommon', 'U'];
        yield 'rare' => ['rare', 'R'];
        yield 'mythic' => ['mythic', 'M'];
        yield 'special' => ['special', 'S'];
        yield 'bonus' => ['bonus', 'B'];
        yield 'unknown' => ['legendary', null];
        yield 'empty' => ['', null];
    }

    #[DataProvider('sourceRarities')]
    public function test_rarity_code_for(string $source, ?string $expected): void
    {
        self::assertSame($expected, (new MagicRules())->rarityCodeFor($source)?->toString());
    }

    public function test_number_is_kept_and_name_is_trimmed_and_collapsed(): void
    {
        $rules = new MagicRules();

        self::assertSame('123a', $rules->numberFromSourceCode('123a'));
        self::assertSame('7★', $rules->numberFromSourceCode('7★'));
        self::assertSame('Jace, the Mind Sculptor', $rules->normalizeName("  Jace,  the\t Mind\nSculptor "));
    }

    public function test_default_rarity_is_common(): void
    {
        self::assertSame('C', (new MagicRules())->defaultRarity()->toString());
    }

    public function test_apply_set_rules_sorts_by_rarity_order(): void
    {
        /** @var \Closure(string...): list<RarityCode> $codes */
        $codes = static fn (string ...$c): array => array_values(array_map(RarityCode::fromString(...), $c));

        $result = (new MagicRules())->applySetRules('CLB', ['a' => $codes('M', 'C', 'R'), 'b' => $codes('B', 'X-odd', 'U')]);

        self::assertSame(['a' => ['C', 'R', 'M'], 'b' => ['U', 'B', 'X-odd']], array_map(
            static fn (array $list): array => array_map(static fn (RarityCode $c): string => $c->toString(), $list),
            $result,
        ));
    }

    /**
     * @return iterable<string, array<mixed>>
     */
    public static function cards(): iterable
    {
        yield 'creature with colors' => [['type_line' => 'Creature — Human Wizard', 'colors' => ['W', 'U']], 'creature', ['w', 'u']];
        yield 'colors are put in WUBRG order' => [['type_line' => 'Creature — Elf', 'colors' => ['G', 'B', 'R']], 'creature', ['b', 'r', 'g']];
        yield 'legendary artifact creature' => [['type_line' => 'Legendary Artifact Creature — Golem', 'colors' => []], 'creature', []];
        yield 'basic land' => [['type_line' => 'Basic Land — Island'], 'land', []];
        yield 'planeswalker' => [['type_line' => 'Legendary Planeswalker — Jace', 'colors' => ['U']], 'planeswalker', ['u']];
        yield 'battle' => [['type_line' => 'Battle — Siege', 'colors' => ['R']], 'battle', ['r']];
        yield 'instant' => [['type_line' => 'Instant', 'colors' => ['U']], 'instant', ['u']];
        yield 'sorcery' => [['type_line' => 'Sorcery', 'colors' => ['B']], 'sorcery', ['b']];
        yield 'artifact' => [['type_line' => 'Artifact — Equipment'], 'artifact', []];
        yield 'enchantment' => [['type_line' => 'Enchantment — Aura', 'colors' => ['W']], 'enchantment', ['w']];
        yield 'enchantment creature is a creature' => [['type_line' => 'Enchantment Creature — Nymph', 'colors' => ['G']], 'creature', ['g']];
        yield 'whole words only' => [['type_line' => 'Landscape'], 'other', []];
        yield 'other' => [['type_line' => 'Scheme'], 'other', []];
        yield 'no type line' => [[], 'other', []];
        yield 'invalid values' => [['type_line' => 42, 'colors' => 'W'], 'other', []];
        yield 'unknown colors are ignored' => [['type_line' => 'Instant', 'colors' => ['W', 'Z', 7]], 'instant', ['w']];
    }

    /**
     * @param array<string, mixed> $card
     * @param list<string>         $tags
     */
    #[DataProvider('cards')]
    public function test_attributes_from(array $card, string $family, array $tags): void
    {
        self::assertSame(['family' => $family, 'tags' => $tags], (new MagicRules())->attributesFrom($card));
    }
}
