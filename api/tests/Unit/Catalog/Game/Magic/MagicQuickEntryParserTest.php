<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Game\Magic;

use App\Catalog\Domain\Finish;
use App\Catalog\Domain\QuickEntry\QuickEntryLine;
use App\Catalog\Domain\QuickEntry\QuickEntryParse;
use App\Catalog\Domain\QuickEntry\QuickEntryRejection;
use App\Catalog\Domain\QuickEntry\QuickEntrySet;
use App\Catalog\Domain\RarityCode;
use App\Catalog\Infrastructure\Game\Magic\MagicRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MagicQuickEntryParserTest extends TestCase
{
    private const FIXTURE = __DIR__.'/../../../../Fixtures/quick-entry/magic.json';

    /** The test set: 123 and 123a (normal, foil), 123e (normal), 2 (normal), 45 (all three finishes), 3 (foil only), 7★ and CLB-662. */
    private function set(): QuickEntrySet
    {
        $r = RarityCode::fromString(...);

        /** @var array<string, list<RarityCode>> $rarities */
        $rarities = [
            '123' => [$r('C')],
            '123a' => [$r('U')],
            '123e' => [$r('C')],
            '45' => [$r('R')],
            '2' => [$r('C')],
            '3' => [$r('C')],
            '7★' => [$r('M')],
            'CLB-662' => [$r('R')],
        ];
        /** @var array<string, array<string, list<Finish>>> $finishes */
        $finishes = [
            '123' => ['C' => [Finish::Normal, Finish::Foil]],
            '123a' => ['U' => [Finish::Normal, Finish::Foil]],
            '123e' => ['C' => [Finish::Normal]],
            '45' => ['R' => [Finish::Normal, Finish::Foil, Finish::Etched]],
            '2' => ['C' => [Finish::Normal]],
            '3' => ['C' => [Finish::Foil]],
            '7★' => ['M' => [Finish::Normal]],
            'CLB-662' => ['R' => [Finish::Normal, Finish::Foil]],
        ];

        return new QuickEntrySet($rarities, (new MagicRules())->rarities(), $finishes);
    }

    /**
     * @return array{lines: list<array{number: string, rarityCode: string, quantity: int, finish: string}>, rejected: list<array{token: string, reason: string}>}
     */
    private function plain(QuickEntryParse $parse): array
    {
        return [
            'lines' => array_map(static fn (QuickEntryLine $line): array => [
                'number' => $line->number,
                'rarityCode' => $line->rarity->toString(),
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
        self::assertSame($expected, $this->plain((new MagicRules())->parseQuickEntry($text, $this->set())));
    }

    public function test_a_spaced_marker_reads_the_leading_quantity_when_the_number_is_not_in_the_set(): void
    {
        $set = new QuickEntrySet(
            ['A9' => [RarityCode::fromString('C')]],
            (new MagicRules())->rarities(),
            ['A9' => ['C' => [Finish::Normal]]],
        );

        foreach (['2 x A9', '2x A9', '2* A9'] as $text) {
            $lines = (new MagicRules())->parseQuickEntry($text, $set)->lines;
            self::assertSame([['A9', 2]], array_map(static fn (QuickEntryLine $line): array => [$line->number, $line->quantity], $lines), $text);
        }
    }

    public function test_the_separators_split_plus_comma_semicolon_and_newline(): void
    {
        self::assertSame(['a', 'b', 'c', 'd', 'e'], preg_split((new MagicRules())->quickEntrySeparators(), "a+b,c;d\ne"));
    }

    public function test_invalid_utf8_is_scrubbed_instead_of_failing(): void
    {
        $parse = (new MagicRules())->parseQuickEntry("\xFF+123", $this->set());

        self::assertSame([['123', 'normal']], array_map(static fn (QuickEntryLine $line): array => [$line->number, $line->finish->value], $parse->lines));
        self::assertSame('unknown_number', $parse->rejected[0]->reason->value);
    }
}
