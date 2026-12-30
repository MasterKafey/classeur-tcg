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
    private function set(string $code = 'PRM01'): QuickEntrySet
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
            $code,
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
        yield 'printed prefix with a hyphen' => ['PRM-007', [['007', 'normal', 1]], []];
        yield 'printed prefix with a space' => ['PRM 007', [['007', 'normal', 1]], []];
        yield 'printed prefix stuck to the number' => ['PRM007', [['007', 'normal', 1]], []];
        yield 'set code prefix in lower case' => ['prm01-007', [['007', 'normal', 1]], []];
        yield 'set code prefix and lettered number' => ['PRM01-005A', [['005A', 'normal', 1]], []];
        yield 'set code prefix stuck to the number' => ['PRM01007', [['007', 'normal', 1]], []];
        yield 'stuck prefix whose number starts like the set code' => ['PRM011', [['011', 'beta', 1]], []];
        yield 'prefix with beta and quantity' => ['PRM-7 b x3, prm 1 beta, PRM-5b*2', [['007', 'beta', 3], ['001', 'beta', 1], ['005B', 'normal', 2]], []];
        yield 'foreign prefix' => ['MS01-005A', [], [['MS01-005A', 'unknown_number']]];
        yield 'foreign prefix without digits' => ['MS-007*2', [], [['MS-007*2', 'unknown_number']]];
        yield 'set code alone' => ['PRM01', [], [['PRM01', 'unknown_number']]];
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

    public function test_the_prefix_follows_the_code_of_the_set(): void
    {
        $parse = (new CyberpunkRules())->parseQuickEntry('MS-007, ms01 1, PRM-007', $this->set('MS01'));

        self::assertSame(['007', '001'], array_map(static fn (QuickEntryLine $l): string => $l->number, $parse->lines));
        self::assertSame(['PRM-007'], array_map(static fn (QuickEntryRejection $r): string => $r->token, $parse->rejected));
    }

    public function test_the_separators_are_those_of_magic(): void
    {
        self::assertSame(['a', 'b', 'c', 'd', 'e'], preg_split((new CyberpunkRules())->quickEntrySeparators(), "a+b,c;d\ne"));
    }
}
