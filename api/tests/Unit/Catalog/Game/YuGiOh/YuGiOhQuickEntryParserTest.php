<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Game\YuGiOh;

use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\QuickEntry\QuickEntryLine;
use App\Catalog\Domain\QuickEntry\QuickEntryParse;
use App\Catalog\Domain\QuickEntry\QuickEntryRejection;
use App\Catalog\Domain\QuickEntry\QuickEntrySet;
use App\Catalog\Domain\Rarity;
use App\Catalog\Domain\RarityCode;
use App\Catalog\Domain\RegionalNumbering;
use App\Catalog\Infrastructure\Game\YuGiOh\YuGiOhQuickEntryParser;
use App\Catalog\Infrastructure\Game\YuGiOh\YuGiOhRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class YuGiOhQuickEntryParserTest extends TestCase
{
    private const FIXTURE = __DIR__.'/../../../../Fixtures/quick-entry/yugioh.json';

    /**
     * @param list<string> $codes
     *
     * @return list<RarityCode>
     */
    private function codes(array $codes): array
    {
        return array_map(RarityCode::fromString(...), $codes);
    }

    /** The test set of the named cases: 002, 003 (C, EA), 012 (C, R), 034 (C, SR, EA, SCR) and A01 (C). */
    private function set(): QuickEntrySet
    {
        return new QuickEntrySet([
            '002' => $this->codes(['C', 'EA']),
            '003' => $this->codes(['C', 'EA']),
            '012' => $this->codes(['C', 'R']),
            '034' => $this->codes(['C', 'SR', 'EA', 'SCR']),
            'A01' => $this->codes(['C']),
        ], (new YuGiOhRules())->rarities());
    }

    private function rarity(string $code, int $order, string $aliases): Rarity
    {
        return new Rarity(GameCode::fromString('yugioh'), RarityCode::fromString($code), $code, $code, $order, false, $aliases, '', null);
    }

    /**
     * @return array{lines: list<array{number: string, rarityCode: string, quantity: int}>, rejected: list<array{token: string, reason: string}>}
     */
    private function plain(QuickEntryParse $parse): array
    {
        return [
            'lines' => array_map(static fn (QuickEntryLine $line): array => [
                'number' => $line->number,
                'rarityCode' => $line->rarity->toString(),
                'quantity' => $line->quantity,
            ], $parse->lines),
            'rejected' => array_map(static fn (QuickEntryRejection $rejection): array => [
                'token' => $rejection->token,
                'reason' => $rejection->reason->value,
            ], $parse->rejected),
        ];
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>}>
     */
    public static function namedCases(): iterable
    {
        /** @var list<array{name: string, text: string, expected: array<string, mixed>}> $cases */
        $cases = json_decode((string) file_get_contents(self::FIXTURE), true, flags: \JSON_THROW_ON_ERROR);
        foreach ($cases as $case) {
            yield $case['name'] => [$case['text'], $case['expected']];
        }
    }

    /**
     * @param array<string, mixed> $expected
     */
    #[DataProvider('namedCases')]
    public function test_named_case(string $text, array $expected): void
    {
        self::assertSame($expected, $this->plain((new YuGiOhRules())->parseQuickEntry($text, $this->set())));
    }

    public function test_aliases_are_tried_from_highest_rarity_order(): void
    {
        // Every alias matches: neither the given order nor its reverse picks the highest rarity, only sorting does.
        $set = new QuickEntrySet(
            ['001' => $this->codes(['LOW', 'MID', 'HIGH'])],
            [$this->rarity('LOW', 10, 'foo'), $this->rarity('HIGH', 30, 'fo'), $this->rarity('MID', 20, '^f')],
        );

        $parse = (new YuGiOhQuickEntryParser())->parse('001 foo', $set);

        self::assertSame(['lines' => [['number' => '001', 'rarityCode' => 'HIGH', 'quantity' => 1]], 'rejected' => []], $this->plain($parse));
    }

    public function test_aliases_are_tried_before_codes_and_empty_aliases_never_match(): void
    {
        $set = new QuickEntrySet(
            ['001' => $this->codes(['LOW', 'HIGH', 'X-odd'])],
            [$this->rarity('LOW', 10, 'high'), $this->rarity('HIGH', 30, '^zzz$'), $this->rarity('X-odd', 900, '')],
        );
        $parser = new YuGiOhQuickEntryParser();

        self::assertSame('LOW', $parser->parse('001 high', $set)->lines[0]->rarity->toString());
        self::assertSame('X-odd', $parser->parse('001 x-odd', $set)->lines[0]->rarity->toString());
    }

    public function test_invalid_alias_regex_is_ignored(): void
    {
        $set = new QuickEntrySet(
            ['001' => $this->codes(['LOW', 'HIGH'])],
            [$this->rarity('LOW', 10, 'foo'), $this->rarity('HIGH', 30, 'fo(')],
        );

        $parse = (new YuGiOhQuickEntryParser())->parse('001 foo', $set);

        self::assertSame(['lines' => [['number' => '001', 'rarityCode' => 'LOW', 'quantity' => 1]], 'rejected' => []], $this->plain($parse));
    }

    public function test_separators_plus_newline_comma_semicolon(): void
    {
        $parse = (new YuGiOhRules())->parseQuickEntry("034+012\n002,003;a01\r\n+ ,;;012 r", $this->set());

        self::assertSame(
            [['034', 'C'], ['012', 'C'], ['002', 'C'], ['003', 'C'], ['A01', 'C'], ['012', 'R']],
            array_map(static fn (QuickEntryLine $line): array => [$line->number, $line->rarity->toString()], $parse->lines),
        );
        self::assertSame([], $parse->rejected);
    }

    public function test_lines_keep_text_order_without_merging(): void
    {
        $parse = (new YuGiOhRules())->parseQuickEntry('012*2+034+012*3+zzz+012*2', $this->set());

        self::assertSame(['lines' => [
            ['number' => '012', 'rarityCode' => 'C', 'quantity' => 2],
            ['number' => '034', 'rarityCode' => 'C', 'quantity' => 1],
            ['number' => '012', 'rarityCode' => 'C', 'quantity' => 3],
            ['number' => '012', 'rarityCode' => 'C', 'quantity' => 2],
        ], 'rejected' => [['token' => 'zzz', 'reason' => 'unknown_number']]], $this->plain($parse));
    }

    public function test_each_quick_hint_parses_to_its_rarity(): void
    {
        $rules = new YuGiOhRules();
        $rarities = $rules->rarities();
        $set = new QuickEntrySet(['001' => array_map(static fn (Rarity $r): RarityCode => $r->code, $rarities)], $rarities);

        foreach ($rarities as $rarity) {
            self::assertNotNull($rarity->quickHint);
            $lines = $rules->parseQuickEntry('001 '.$rarity->quickHint, $set)->lines;
            self::assertCount(1, $lines, $rarity->quickHint);
            self::assertSame($rarity->code->toString(), $lines[0]->rarity->toString(), $rarity->quickHint);
        }
    }

    public function test_invalid_utf8_is_scrubbed_instead_of_failing(): void
    {
        $parse = (new YuGiOhRules())->parseQuickEntry("034 \xFF+012", $this->set());

        self::assertSame([['012', 'C']], array_map(static fn (QuickEntryLine $line): array => [$line->number, $line->rarity->toString()], $parse->lines));
        self::assertSame('unknown_rarity', $parse->rejected[0]->reason->value);
    }

    /** LOB as the catalogue knows it, with the French numbering of Yugipedia for three cards. */
    private function lob(): QuickEntrySet
    {
        return new QuickEntrySet([
            '001' => $this->codes(['UR']),
            '004' => $this->codes(['C']),
            '005' => $this->codes(['UR']),
        ], (new YuGiOhRules())->rarities(), code: 'LOB', regionalCodes: ['LDD', 'LDB'], regionalNumbering: RegionalNumbering::fromArray([
            'LDD-F' => ['001' => '001', '002' => '004', '003' => '005'],
        ]));
    }

    public function test_numbers_printed_on_french_cards_become_the_english_numbers(): void
    {
        $parse = new YuGiOhQuickEntryParser()->parse('LDD-F001 + ldd-f002*3 + LDD-F003 ur, 2', $this->lob());

        self::assertSame([
            'lines' => [
                ['number' => '001', 'rarityCode' => 'UR', 'quantity' => 1],
                ['number' => '004', 'rarityCode' => 'C', 'quantity' => 3],
                ['number' => '005', 'rarityCode' => 'UR', 'quantity' => 1],
            ],
            'rejected' => [['token' => '2', 'reason' => 'unknown_number']],
        ], $this->plain($parse));
        self::assertSame('ldd-f002*3', $parse->lines[1]->token);
    }

    public function test_a_quantity_and_rarity_after_a_french_number_refer_to_its_english_card(): void
    {
        $parse = new YuGiOhQuickEntryParser()->parse('LDD-F002 + 2c', $this->lob());

        self::assertSame([['number' => '004', 'rarityCode' => 'C', 'quantity' => 1], ['number' => '004', 'rarityCode' => 'C', 'quantity' => 2]], $this->plain($parse)['lines']);
    }

    public function test_the_set_code_typed_with_the_number_is_read_as_the_number(): void
    {
        self::assertSame(
            [['number' => '004', 'rarityCode' => 'C', 'quantity' => 1], ['number' => '005', 'rarityCode' => 'UR', 'quantity' => 2], ['number' => '005', 'rarityCode' => 'UR', 'quantity' => 1]],
            $this->plain(new YuGiOhQuickEntryParser()->parse('LOB-004 + lob-en005 x2 + LDD-F003ur', $this->lob()))['lines'],
        );
    }

    public function test_a_regional_number_without_a_verified_counterpart_is_refused_not_guessed(): void
    {
        $parse = new YuGiOhQuickEntryParser()->parse('LDD-F099 + LDD-I001 + LDB-P001 + LOB-E001 + MRD-001', $this->lob());

        self::assertSame([
            'lines' => [],
            'rejected' => [
                ['token' => 'LDD-F099', 'reason' => 'regional_number_unverified'],
                ['token' => 'LDD-I001', 'reason' => 'regional_number_unverified'],
                ['token' => 'LDB-P001', 'reason' => 'regional_number_unverified'],
                ['token' => 'LOB-E001', 'reason' => 'regional_number_unverified'],
                ['token' => 'MRD-001', 'reason' => 'unknown_number'],
            ],
        ], $this->plain($parse));
    }

    public function test_a_french_wc4_card_is_the_european_card_not_the_north_american_one(): void
    {
        $set = new QuickEntrySet([
            '002' => $this->codes(['PSCR']),
            'E002' => $this->codes(['PSCR']),
        ], (new YuGiOhRules())->rarities(), code: 'WC4');

        self::assertSame(
            [['number' => 'E002', 'rarityCode' => 'PSCR', 'quantity' => 1], ['number' => 'E002', 'rarityCode' => 'PSCR', 'quantity' => 1], ['number' => '002', 'rarityCode' => 'PSCR', 'quantity' => 1], ['number' => 'E002', 'rarityCode' => 'PSCR', 'quantity' => 1]],
            $this->plain(new YuGiOhQuickEntryParser()->parse('WC4-F002 + wc4-e002 + 002 + E002', $set))['lines'],
        );
    }
}
