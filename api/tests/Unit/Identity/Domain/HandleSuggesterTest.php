<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Domain;

use App\Identity\Domain\Handle;
use App\Identity\Domain\HandleSuggester;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HandleSuggesterTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function displayNames(): iterable
    {
        yield 'simple name' => ['Etoily', 'etoily'];
        yield 'two words with a dash' => ['Anne-Sophie Cousteix', 'anne-sophie-cousteix'];
        yield 'accents and punctuation' => ['Ça brûle !', 'ca-brule'];
        yield 'symbols only' => ['★★★', 'collectionneur'];
        yield 'too short' => ['Al', 'collectionneur'];
        yield 'reserved' => ['Admin', 'collectionneur'];
        yield 'emoji around a name' => ['🎴 Jean 🎴', 'jean'];
        yield 'non-latin script' => ['東京', 'dong-jing'];
        yield 'repeated separators' => ['Jean  --  Paul__2', 'jean-paul-2'];
        yield 'invalid UTF-8' => ["\xff\xfe", 'collectionneur'];
    }

    #[DataProvider('displayNames')]
    public function test_base_is_derived_from_the_display_name(string $displayName, string $expected): void
    {
        self::assertSame($expected, HandleSuggester::base($displayName));
    }

    public function test_a_long_name_is_cut_to_30_characters_without_a_trailing_dash(): void
    {
        // 40 characters; the 30th one is a space, which would end the cut handle with a dash.
        $name = 'abcdefghij abcdefghij abcdefg klmnopqrst';

        self::assertSame('abcdefghij-abcdefghij-abcdefg', HandleSuggester::base($name));
        self::assertSame(str_repeat('a', 30), HandleSuggester::base(str_repeat('a', 40)));
    }

    public function test_the_first_candidate_is_the_base_then_numbered_suffixes(): void
    {
        self::assertSame('jean-dupont', HandleSuggester::candidate('jean-dupont', 1));
        self::assertSame('jean-dupont-2', HandleSuggester::candidate('jean-dupont', 2));
        self::assertSame('jean-dupont-13', HandleSuggester::candidate('jean-dupont', 13));
    }

    public function test_the_base_is_cut_so_that_the_suffix_fits(): void
    {
        self::assertSame(str_repeat('a', 28).'-2', HandleSuggester::candidate(str_repeat('a', 30), 2));
        // A cut that would leave a dash before the suffix drops it too.
        self::assertSame(str_repeat('a', 27).'-2', HandleSuggester::candidate(str_repeat('a', 27).'-bc', 2));
        foreach ([2, 10, 100, 1000] as $rank) {
            self::assertSame(30, \strlen(Handle::fromString(HandleSuggester::candidate(str_repeat('a', 30), $rank))->toString()));
        }
    }

    public function test_the_fallback_gets_suffixes_too(): void
    {
        self::assertSame('collectionneur-3', HandleSuggester::candidate(HandleSuggester::base('★'), 3));
    }

    public function test_every_candidate_starts_with_the_family_prefix(): void
    {
        self::assertSame('jean', HandleSuggester::familyPrefix('jean'));
        self::assertSame(str_repeat('a', 20), HandleSuggester::familyPrefix(str_repeat('a', 30)));
        // A cut ending on a dash drops it, so that truncated candidates still start with the prefix.
        $base = str_repeat('a', 19).'-'.str_repeat('b', 10);
        self::assertSame(str_repeat('a', 19), HandleSuggester::familyPrefix($base));
        foreach ([1, 2, 10, 1000, 999999999] as $rank) {
            self::assertStringStartsWith(HandleSuggester::familyPrefix($base), HandleSuggester::candidate($base, $rank));
            self::assertStringStartsWith(HandleSuggester::familyPrefix(str_repeat('a', 30)), HandleSuggester::candidate(str_repeat('a', 30), $rank));
        }
    }

    public function test_first_free_takes_the_smallest_free_rank(): void
    {
        self::assertSame('jean', HandleSuggester::firstFree('jean', []));
        self::assertSame('jean', HandleSuggester::firstFree('jean', ['jeanne', 'jean-2']));
        self::assertSame('jean-3', HandleSuggester::firstFree('jean', ['jean', 'jean-2', 'jean-4', 'jeanne']));
        self::assertSame(
            str_repeat('a', 27).'-10',
            HandleSuggester::firstFree(str_repeat('a', 30), array_map(
                static fn (int $rank): string => HandleSuggester::candidate(str_repeat('a', 30), $rank),
                range(1, 9),
            )),
        );
    }

    public function test_a_random_candidate_is_a_valid_handle_with_six_random_characters(): void
    {
        self::assertMatchesRegularExpression('/^jean-[a-z0-9]{6}$/', HandleSuggester::randomCandidate('jean'));
        $long = HandleSuggester::randomCandidate(str_repeat('a', 22).'-'.str_repeat('b', 7));
        self::assertMatchesRegularExpression('/^a{22}-[a-z0-9]{6}$/', $long);
        Handle::fromString($long);
        self::assertNotSame(HandleSuggester::randomCandidate('jean'), HandleSuggester::randomCandidate('jean'));
    }
}
