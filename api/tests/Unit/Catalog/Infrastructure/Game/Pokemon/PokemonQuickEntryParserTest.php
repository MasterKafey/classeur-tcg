<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Infrastructure\Game\Pokemon;

use App\Catalog\Domain\Finish;
use App\Catalog\Domain\QuickEntry\QuickEntryLine;
use App\Catalog\Domain\QuickEntry\QuickEntryParse;
use App\Catalog\Domain\QuickEntry\QuickEntryRejection;
use App\Catalog\Domain\QuickEntry\QuickEntrySet;
use App\Catalog\Domain\RarityCode;
use App\Catalog\Infrastructure\Game\Pokemon\PokemonRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PokemonQuickEntryParserTest extends TestCase
{
    /** The PKD demo set. */
    private function set(): QuickEntrySet
    {
        $r = RarityCode::fromString(...);

        return new QuickEntrySet(
            ['001' => [$r('C')], '002' => [$r('U')], '003' => [$r('RR')], '004' => [$r('R')], '005' => [$r('SIR')], 'TG01' => [$r('UR')]],
            (new PokemonRules())->rarities(),
            [
                '001' => ['C' => [Finish::Normal, Finish::Reverse]],
                '002' => ['U' => [Finish::Normal, Finish::Reverse, Finish::Pokeball, Finish::Masterball]],
                '003' => ['RR' => [Finish::Normal]],
                '004' => ['R' => [Finish::Normal, Finish::Reverse, Finish::Cosmos]],
                '005' => ['SIR' => [Finish::Normal]],
                'TG01' => ['UR' => [Finish::Normal]],
            ],
        );
    }

    /**
     * @return array{lines: list<array{number: string, quantity: int, finish: string}>, rejected: list<array{token: string, reason: string}>}
     */
    private function plain(QuickEntryParse $parse): array
    {
        return [
            'lines' => array_map(static fn (QuickEntryLine $line): array => [
                'number' => $line->number,
                'quantity' => $line->quantity,
                'finish' => $line->finish->value,
            ], $parse->lines),
            'rejected' => array_map(static fn (QuickEntryRejection $rejection): array => [
                'token' => $rejection->token,
                'reason' => $rejection->reason->value,
            ], $parse->rejected),
        ];
    }

    /**
     * @return iterable<string, array{string, list<array{string, string, int}>, list<array{string, string}>}>
     */
    public static function cases(): iterable
    {
        yield 'base with quantity' => ['003*2', [['003', 'normal', 2]], []];
        yield 'reverse' => ['1 r', [['001', 'reverse', 1]], []];
        yield 'pokeball with quantity' => ['2 pb*3', [['002', 'pokeball', 3]], []];
        yield 'masterball' => ['2 mb', [['002', 'masterball', 1]], []];
        yield 'cosmos' => ['4 c', [['004', 'cosmos', 1]], []];
        yield 'full words' => ['2 masterball', [['002', 'masterball', 1]], []];
        yield 'holo not in the card' => ['4 h', [], [['4 h', 'finish_not_in_card']]];
        yield 'lettered number, any case' => ['tg01', [['TG01', 'normal', 1]], []];
        yield 'leading zeros on both sides' => ['0001, 5', [['001', 'normal', 1], ['005', 'normal', 1]], []];
        yield 'separators' => ['001, 002 r; 003', [['001', 'normal', 1], ['002', 'reverse', 1], ['003', 'normal', 1]], []];
        yield 'unknown number' => ['999', [], [['999', 'unknown_number']]];
        yield 'unknown finish' => ['1 zz', [], [['1 zz', 'unknown_finish']]];
        yield 'quantity out of range' => ['1*0', [], [['1*0', 'invalid_quantity']]];
    }

    /**
     * @param list<array{string, string, int}> $lines
     * @param list<array{string, string}>      $rejected
     */
    #[DataProvider('cases')]
    public function test_case(string $text, array $lines, array $rejected): void
    {
        $plain = $this->plain((new PokemonRules())->parseQuickEntry($text, $this->set()));

        self::assertSame($lines, array_map(static fn (array $l): array => [$l['number'], $l['finish'], $l['quantity']], $plain['lines']));
        self::assertSame($rejected, array_map(static fn (array $r): array => [$r['token'], $r['reason']], $plain['rejected']));
    }

    public function test_the_separators_are_those_of_magic(): void
    {
        self::assertSame(['a', 'b', 'c', 'd', 'e'], preg_split((new PokemonRules())->quickEntrySeparators(), "a+b,c;d\ne"));
    }
}
