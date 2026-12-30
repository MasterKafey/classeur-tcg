<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Game\YuGiOh;

use App\Catalog\Domain\RarityCode;
use App\Catalog\Infrastructure\Game\YuGiOh\YuGiOhRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class YuGiOhRulesTest extends TestCase
{
    private function rules(): YuGiOhRules
    {
        return new YuGiOhRules();
    }

    /**
     * @param list<string> $codes
     *
     * @return list<RarityCode>
     */
    private function codes(array $codes): array
    {
        return array_map(RarityCode::fromString(...), $codes);
    }

    /**
     * @param list<RarityCode> $codes
     *
     * @return list<string>
     */
    private function strings(array $codes): array
    {
        return array_map(static fn (RarityCode $c): string => $c->toString(), $codes);
    }

    public function test_number_from_mamo_en001_is_001(): void
    {
        self::assertSame('001', $this->rules()->numberFromSourceCode('MAMO-EN001'));
    }

    public function test_number_from_lob_e001_is_001(): void
    {
        self::assertSame('001', $this->rules()->numberFromSourceCode('LOB-E001'));
    }

    public function test_number_from_sdk_001_is_001(): void
    {
        self::assertSame('001', $this->rules()->numberFromSourceCode('SDK-001'));
    }

    public function test_number_from_l5dd_ena01_is_a01(): void
    {
        self::assertSame('A01', $this->rules()->numberFromSourceCode('L5DD-ENA01'));
    }

    public function test_name_entities_are_decoded(): void
    {
        self::assertSame("Legendary 5D's Decks", $this->rules()->normalizeName('Legendary 5D&apos;s Decks'));
    }

    #[DataProvider('ignored')]
    public function test_new_and_numeric_rarities_are_ignored(string $value): void
    {
        self::assertNull($this->rules()->rarityCodeFor($value));
    }

    /** @return iterable<string, array{string}> */
    public static function ignored(): iterable
    {
        yield 'new' => ['New'];
        yield 'empty' => [''];
        yield 'blank' => ['  '];
        yield 'two' => ['2'];
        yield 'three' => ['3'];
    }

    public function test_short_print_maps_to_common(): void
    {
        self::assertSame('C', $this->rules()->rarityCodeFor('Short Print')?->toString());
        self::assertSame('C', $this->rules()->rarityCodeFor('Super Short Print')?->toString());
        self::assertSame('C', $this->rules()->rarityCodeFor('Common')?->toString());
    }

    public function test_known_rarities_are_mapped(): void
    {
        $expected = [
            'Rare' => 'R', 'Super Rare' => 'SR', 'Ultra Rare' => 'UR', 'Ultimate Rare' => 'UTR',
            'Secret Rare' => 'SCR', 'Ghost Rare' => 'GR', 'Prismatic Secret Rare' => 'PRSR',
            'Platinum Secret Rare' => 'PSCR', 'Quarter Century Secret Rare' => 'QCSR',
            "Collector's Rare" => 'CR', 'Starlight Rare' => 'STR', 'Grand Master Rare' => 'GMR',
        ];
        foreach ($expected as $source => $code) {
            self::assertSame($code, $this->rules()->rarityCodeFor($source)?->toString(), $source);
        }
        self::assertSame('CR', $this->rules()->rarityCodeFor('Collector&apos;s Rare ')?->toString());
    }

    public function test_extended_art_labels_map_to_ea(): void
    {
        // YGOPRODeck lists Extended Arts as "New" today; a later relabel must not create a generated rarity.
        foreach (['Extended Art', 'Ultra Rare (Extended Art)', 'Extended Art Rare', 'Ultra Rare Extended Art', 'ultra rare (extended art) '] as $source) {
            self::assertSame('EA', $this->rules()->rarityCodeFor($source)?->toString(), $source);
        }
    }

    public function test_unknown_rarity_gets_generated_code(): void
    {
        self::assertSame('X-mosaic-rare', $this->rules()->rarityCodeFor('Mosaic Rare')?->toString());
        self::assertSame('X-a-b', $this->rules()->rarityCodeFor('--A  &  B--')?->toString());
        self::assertSame(42, \strlen($this->rules()->rarityCodeFor(str_repeat('a', 60))?->toString() ?? ''));
        $shared = 'Duel Terminal Normal Parallel Rare ';
        self::assertNotSame(
            $this->rules()->rarityCodeFor($shared.'Alpha')?->toString(),
            $this->rules()->rarityCodeFor($shared.'Beta')?->toString(),
            'long labels sharing their first 40 characters',
        );
    }

    public function test_default_rarity_is_common(): void
    {
        self::assertSame('C', $this->rules()->defaultRarity()->toString());
    }

    public function test_mamo_001_to_020_get_extended_art_and_019_020_lose_ultra_rare(): void
    {
        $result = $this->rules()->applySetRules('MAMO', [
            '001' => $this->codes(['UR', 'C']),
            '019' => $this->codes(['UR', 'SR']),
            '020' => $this->codes(['UR']),
            '021' => $this->codes(['UR']),
            '002' => $this->codes(['EA', 'R', 'X-foo']),
        ]);

        self::assertSame(['C', 'UR', 'EA'], $this->strings($result['001']));
        self::assertSame(['SR', 'EA'], $this->strings($result['019']));
        self::assertSame(['EA'], $this->strings($result['020']));
        self::assertSame(['UR'], $this->strings($result['021']));
        self::assertSame(['R', 'EA', 'X-foo'], $this->strings($result['002']));
    }

    public function test_other_sets_only_get_sorted_printings(): void
    {
        $result = $this->rules()->applySetRules('LOB', ['001' => $this->codes(['UR', 'C'])]);
        self::assertSame(['C', 'UR'], $this->strings($result['001']));
    }

    public function test_rarities_table_matches_the_spec(): void
    {
        $expected = [
            ['C', 'Commune', 'Commune', 10, false, '^c$|^com', 'common', 'c'],
            ['R', 'Rare', 'Rare', 20, false, '^r$|^rare$', 'rare', 'r'],
            ['SR', 'Super Rare', 'Super', 30, false, '^super', 'super rare', 'super'],
            ['UR', 'Ultra Rare', 'UR', 40, false, '^u\.?r$|^ultra(rare)?$', 'ultra rare', 'ur'],
            ['EA', 'UR extended art', 'Extended', 45, false, 'ext', 'extended art', 'extend art'],
            ['UTR', 'Ultimate Rare', 'Ultimate', 50, false, '^utr$|ultim', 'ultimate rare', 'ultimate'],
            ['SCR', 'Rare Secrète', 'Secrète', 60, false, '^scr$|secr|^sr$', 'secret rare', 'sr'],
            ['GR', 'Ghost Rare', 'Ghost', 70, true, 'ghost|^gr$', 'ghost rare', 'ghost'],
            ['PRSR', 'Prismatic Secret Rare', 'Prismatique', 72, true, 'prism', 'prismatic secret rare', 'prism'],
            ['PSCR', 'Platinum Secret Rare', 'Platine', 74, true, 'plat', 'platinum secret rare', 'platine'],
            ['QCSR', 'Quarter Century Secret Rare', '25e anniv.', 76, true, 'quarter|^qc|25', 'quarter century', 'quarter'],
            ['CR', "Collector's Rare", 'Collector', 78, true, 'collec|^cr$', "collector's rare", 'collector'],
            ['STR', 'Starlight', 'Starlight', 80, true, 'star', 'starlight', 'starlight'],
            ['GMR', 'Grand Master', 'GMR', 90, true, 'gmr|grand', 'grand master', 'gmr'],
        ];
        $actual = array_map(static fn ($r): array => [
            $r->code->toString(), $r->label, $r->shortLabel, $r->sortOrder, $r->prestige, $r->quickAliases, $r->ebayKeyword, $r->quickHint,
        ], $this->rules()->rarities());

        self::assertSame($expected, $actual);
        foreach ($this->rules()->rarities() as $rarity) {
            self::assertSame('yugioh', $rarity->game->toString());
        }
    }

    public function test_spell_trap_and_monster_attributes(): void
    {
        $rules = $this->rules();
        self::assertSame(['family' => 'spell', 'tags' => ['quick-play']], $rules->attributesFrom(['type' => 'Spell Card', 'race' => 'Quick-Play']));
        self::assertSame(['family' => 'trap', 'tags' => ['counter']], $rules->attributesFrom(['type' => 'Trap Card', 'race' => 'Counter']));
        self::assertSame(['family' => 'monster', 'tags' => ['synchro', 'tuner', 'effect']], $rules->attributesFrom(['type' => 'Synchro Tuner Effect Monster']));
        self::assertSame(['family' => 'monster', 'tags' => ['normal']], $rules->attributesFrom(['type' => 'Normal Monster']));
        self::assertSame(['family' => 'monster', 'tags' => ['tuner', 'normal']], $rules->attributesFrom(['type' => 'Normal Tuner Monster']));
        self::assertSame(['family' => 'monster', 'tags' => ['pendulum', 'normal']], $rules->attributesFrom(['type' => 'Pendulum Normal Monster']));
        self::assertSame(['family' => 'monster', 'tags' => ['pendulum', 'effect']], $rules->attributesFrom(['type' => 'Pendulum Effect Monster']));
        self::assertSame(['family' => 'monster', 'tags' => ['effect']], $rules->attributesFrom(['type' => 'Abnormal Monster']), 'a whole word only');
        self::assertSame(['family' => 'monster', 'tags' => ['pendulum', 'effect']], $rules->attributesFrom(['type' => 'Pendulum Effect Monster']));
        self::assertSame(['family' => 'monster', 'tags' => ['link', 'effect']], $rules->attributesFrom(['type' => 'Link Monster']));
    }
}
