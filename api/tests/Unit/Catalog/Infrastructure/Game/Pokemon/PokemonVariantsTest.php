<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Infrastructure\Game\Pokemon;

use App\Catalog\Domain\Finish;
use App\Catalog\Infrastructure\Game\Pokemon\PokemonVariants;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PokemonVariantsTest extends TestCase
{
    /**
     * @return iterable<string, array{list<array{type: string, foil?: ?string, cardmarket?: ?int}>, list<string>}>
     */
    public static function table(): iterable
    {
        yield 'normal' => [[['type' => 'Normal']], ['normal']];
        yield 'holo alone is normal' => [[['type' => 'Holo']], ['normal']];
        yield 'holo next to normal is holo' => [[['type' => 'Normal'], ['type' => 'Holo']], ['normal', 'holo']];
        yield 'reverse' => [[['type' => 'Reverse']], ['reverse']];
        yield 'reverse pokeball' => [[['type' => 'Reverse', 'foil' => 'Pokéball']], ['pokeball']];
        yield 'reverse masterball' => [[['type' => 'Reverse', 'foil' => 'Masterball']], ['masterball']];
        yield 'holo cosmos' => [[['type' => 'Holo', 'foil' => 'Cosmos']], ['cosmos']];
        yield 'lowercase types' => [[['type' => 'normal'], ['type' => 'reverse']], ['normal', 'reverse']];
    }

    /**
     * @param list<array{type: string, foil?: ?string, cardmarket?: ?int}> $variants
     * @param list<string>                                                 $expected
     */
    #[DataProvider('table')]
    public function test_the_mapping_table(array $variants, array $expected): void
    {
        $finishes = array_map(static fn (array $v): string => $v['finish']->value, PokemonVariants::finishesOf($variants));

        self::assertSame($expected, $finishes);
    }

    public function test_the_cardmarket_ids_follow_their_variant(): void
    {
        $result = PokemonVariants::finishesOf([
            ['type' => 'Normal', 'cardmarket' => 10],
            ['type' => 'Reverse', 'foil' => null],
            ['type' => 'Reverse', 'foil' => 'Masterball', 'cardmarket' => 12],
        ]);

        self::assertSame(
            [[Finish::Normal, 10], [Finish::Reverse, null], [Finish::Masterball, 12]],
            array_map(static fn (array $r): array => [$r['finish'], $r['cardmarketId']], $result),
        );
    }

    public function test_unknown_pattern_is_skipped(): void
    {
        self::assertSame([], PokemonVariants::finishesOf([['type' => 'Reverse', 'foil' => 'Etoile']]));
    }

    public function test_ignored_combinations_are_reported_to_the_callback(): void
    {
        $skipped = [];
        $result = PokemonVariants::finishesOf(
            [
                ['type' => 'Normal'],
                ['type' => 'Holo', 'foil' => 'Mystery'],
                ['type' => 'Shiny'],
            ],
            static function (string $type, ?string $foil) use (&$skipped): void {
                $skipped[] = [$type, $foil];
            },
        );

        self::assertCount(1, $result);
        self::assertSame([['Holo', 'Mystery'], ['Shiny', null]], $skipped);
    }

    public function test_duplicate_finish_keeps_first(): void
    {
        $result = PokemonVariants::finishesOf([
            ['type' => 'Normal', 'cardmarket' => 1],
            ['type' => 'Normal', 'cardmarket' => 2],
        ]);

        self::assertCount(1, $result);
        self::assertSame(1, $result[0]['cardmarketId']);
    }

    /**
     * @param array{normal?: bool, holo?: bool, reverse?: bool} $flags
     *
     * @return list<string>
     */
    private static function flagFinishes(array $flags): array
    {
        return array_map(static fn (array $r): string => $r['finish']->value, PokemonVariants::fromFlags($flags));
    }

    public function test_flags_without_details(): void
    {
        self::assertSame(['normal', 'reverse'], self::flagFinishes(['normal' => true, 'reverse' => true]));
        self::assertSame(['normal'], self::flagFinishes(['holo' => true]));
        self::assertSame(['normal', 'holo', 'reverse'], self::flagFinishes(['normal' => true, 'holo' => true, 'reverse' => true]));
        self::assertSame([null, null], array_column(PokemonVariants::fromFlags(['normal' => true, 'reverse' => true]), 'cardmarketId'));
    }
}
