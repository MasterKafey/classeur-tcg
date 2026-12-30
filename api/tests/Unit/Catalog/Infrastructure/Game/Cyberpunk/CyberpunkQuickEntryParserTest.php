<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Infrastructure\Game\Cyberpunk;

use App\Catalog\Domain\Finish;
use App\Catalog\Domain\QuickEntry\QuickEntryLine;
use App\Catalog\Domain\QuickEntry\QuickEntryRejection;
use App\Catalog\Domain\QuickEntry\QuickEntrySet;
use App\Catalog\Domain\RarityCode;
use App\Catalog\Infrastructure\Game\Cyberpunk\CyberpunkRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CyberpunkQuickEntryParserTest extends TestCase
{
    private function set(): QuickEntrySet
    {
        $r = RarityCode::fromString(...);

        return new QuickEntrySet(
            ['001' => [$r('C')], '005A' => [$r('R')], '005B' => [$r('R')], '007' => [$r('IL')], 'B002' => [$r('R')], '011' => [$r('NR')]],
            (new CyberpunkRules())->rarities(),
            [
                '001' => ['C' => [Finish::Normal, Finish::Beta]],
                '005A' => ['R' => [Finish::Normal]],
                '005B' => ['R' => [Finish::Normal, Finish::Beta]],
                '007' => ['IL' => [Finish::Normal, Finish::Beta]],
                'B002' => ['R' => [Finish::Beta]],
                '011' => ['NR' => [Finish::Beta]],
            ],
        );
    }

    /**
     * @return iterable<string, array{string, list<array{string, string, int}>, list<array{string, string}>}>
     */
    public static function cases(): iterable
    {
        yield 'number alone' => ['1', [['001', 'normal', 1]], []];
        yield 'beta letter' => ['1 b', [['001', 'beta', 1]], []];
        yield 'beta letter stuck to the number' => ['1b', [['001', 'beta', 1]], []];
        yield 'beta word' => ['1 beta', [['001', 'beta', 1]], []];
        yield 'quantity' => ['7*2', [['007', 'normal', 2]], []];
        yield 'beta with quantity' => ['7 b x3', [['007', 'beta', 3]], []];
        yield 'trailing letter' => ['5a', [['005A', 'normal', 1]], []];
        yield 'alternative art before beta' => ['5b', [['005B', 'normal', 1]], []];
        yield 'beta of the alternative art' => ['5b b', [['005B', 'beta', 1]], []];
        yield 'beta not in the card' => ['5a b', [], [['5a b', 'finish_not_in_card']]];
        yield 'leading letter' => ['b2', [['B002', 'beta', 1]], []];
        yield 'leading letter, full number' => ['B002', [['B002', 'beta', 1]], []];
        yield 'beta only card' => ['11', [['011', 'beta', 1]], []];
        yield 'unknown finish' => ['1 z', [], [['1 z', 'unknown_finish']]];
        yield 'unknown number' => ['999', [], [['999', 'unknown_number']]];
        yield 'separators' => ['1, 7 b; 5a + 11', [['001', 'normal', 1], ['007', 'beta', 1], ['005A', 'normal', 1], ['011', 'beta', 1]], []];
        yield 'quantity out of range' => ['1*0', [], [['1*0', 'invalid_quantity']]];
    }

    /**
     * @param list<array{string, string, int}> $lines
     * @param list<array{string, string}>      $rejected
     */
    #[DataProvider('cases')]
    public function test_case(string $text, array $lines, array $rejected): void
    {
        $parse = (new CyberpunkRules())->parseQuickEntry($text, $this->set());

        self::assertSame($lines, array_map(static fn (QuickEntryLine $l): array => [$l->number, $l->finish->value, $l->quantity], $parse->lines));
        self::assertSame($rejected, array_map(static fn (QuickEntryRejection $r): array => [$r->token, $r->reason->value], $parse->rejected));
    }

    public function test_the_separators_are_those_of_magic(): void
    {
        self::assertSame(['a', 'b', 'c', 'd', 'e'], preg_split((new CyberpunkRules())->quickEntrySeparators(), "a+b,c;d\ne"));
    }
}
