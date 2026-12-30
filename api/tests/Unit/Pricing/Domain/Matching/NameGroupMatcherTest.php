<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pricing\Domain\Matching;

use App\Pricing\Domain\MarketProduct;
use App\Pricing\Domain\Matching\MatchResult;
use App\Pricing\Domain\Matching\NameGroupMatcher;
use App\Pricing\Domain\Matching\PrintingToMatch;
use App\Pricing\Domain\Port\MarketProductRepository;
use App\Pricing\Domain\PriceMapping;
use App\Pricing\Domain\PriceVariant;
use App\Pricing\Domain\ProductId;
use App\Pricing\Domain\SetMarketLink;
use App\Tests\Pricing\InMemory\InMemoryMarketProductRepository;
use PHPUnit\Framework\TestCase;

/**
 * Versions named as Deckodex names them, against a real excerpt of the Cardmarket product list of game 23
 * (tests/Fixtures/cardmarket/cyberpunk/products.json).
 */
final class NameGroupMatcherTest extends TestCase
{
    private const GAME = 'cyberpunk';
    private const SET = 'ms01';
    private const FOIL_RARITIES = ['R', 'E', 'S', 'IO', 'IL', 'IS', 'NR'];
    private const RARITY_ORDER = ['C' => 10, 'U' => 20, 'R' => 30, 'E' => 40, 'S' => 50, 'IO' => 55, 'IL' => 60, 'IS' => 70, 'NR' => 80];

    /** Ten versions of MS01: number => [English name, rarity]. */
    private const MS01 = [
        '001' => ['Adam Smasher: Ender of Legends', 'E'],
        '141' => ['Adam Smasher: Ender of Legends', 'IL'],
        '002' => ['Dexter DeShawn: Off the Grid', 'R'],
        '142' => ['Dexter DeShawn: Off the Grid', 'IL'],
        '004' => ['Royce: Psycho on the Edge', 'R'],
        '143' => ['Royce: Psycho on the Edge', 'IL'],
        '005A' => ['V: Streetkid', 'R'],
        '005B' => ['V: Streetkid', 'R'],
        '144' => ['V: Streetkid', 'IL'],
        '025' => ['Mantis Blades', 'C'],
    ];

    /** @var array<string, string> "number finish" => random printing identifier */
    private array $ids = [];

    public function test_beta_versions_of_ms01_map_to_6714(): void
    {
        $result = $this->matcher()->match($this->ms01('beta'), null, [], $this->products(), self::GAME);

        self::assertSame(6714, $result->expansionId);
        self::assertSame([
            '001' => [905088, PriceVariant::Foil],
            '141' => [905229, PriceVariant::Foil],
            '002' => [905089, PriceVariant::Foil],
            '142' => [905230, PriceVariant::Foil],
            '004' => [905091, PriceVariant::Foil],
            '143' => [905231, PriceVariant::Foil],
            '005A' => [905092, PriceVariant::Foil],
            '005B' => [905093, PriceVariant::Foil],
            '144' => [905232, PriceVariant::Foil],
            '025' => [905113, PriceVariant::Normal],
        ], $this->byNumber($result, 'beta'));
        self::assertSame([], $result->unmatchedCardIds);
        self::assertNull($result->reason);
    }

    public function test_normal_versions_of_ms01_map_to_6761_once_6714_is_taken(): void
    {
        $result = $this->matcher()->match($this->ms01('normal'), null, [], $this->products(), self::GAME, [6714]);

        self::assertSame(6761, $result->expansionId);
        self::assertSame([
            '001' => [920398, PriceVariant::Foil],
            '141' => [920648, PriceVariant::Foil],
            '002' => [920419, PriceVariant::Foil],
            '142' => [920649, PriceVariant::Foil],
            '004' => [920421, PriceVariant::Foil],
            '143' => [920650, PriceVariant::Foil],
            '005A' => [920422, PriceVariant::Foil],
            '005B' => [920423, PriceVariant::Foil],
            '144' => [920651, PriceVariant::Foil],
            '025' => [920463, PriceVariant::Normal],
        ], $this->byNumber($result, 'normal'));
        self::assertSame([], $result->unmatchedCardIds);
    }

    public function test_pre_release_editions_map_to_6718_and_6765(): void
    {
        $beta = [
            $this->printing('001', 'Adam Smasher: Ender of Legends', 'E', 'beta'),
            $this->printing('B002', 'Royce: Psycho on the Edge', 'R', 'beta'),
            $this->printing('011', 'Mantis Blades', 'NR', 'beta'),
        ];
        $result = $this->matcher()->match($beta, null, [], $this->products(), self::GAME);

        self::assertSame(6718, $result->expansionId);
        self::assertSame([
            '001' => [905037, PriceVariant::Foil],
            'B002' => [905038, PriceVariant::Foil],
            '011' => [905047, PriceVariant::Foil],
        ], $this->byNumber($result, 'beta'));

        $normal = [
            $this->printing('001', 'Adam Smasher: Ender of Legends', 'E', 'normal'),
            $this->printing('002', 'Dexter DeShawn: Off the Grid', 'R', 'normal'),
            $this->printing('003', 'Royce: Psycho on the Edge', 'R', 'normal'),
        ];
        $result = $this->matcher()->match($normal, null, [], $this->products(), self::GAME, [6718]);

        self::assertSame(6765, $result->expansionId);
        self::assertSame([
            '001' => [920517, PriceVariant::Foil],
            '002' => [920518, PriceVariant::Foil],
            '003' => [920519, PriceVariant::Foil],
        ], $this->byNumber($result, 'normal'));
    }

    public function test_twins_of_the_same_rarity_are_ordered_by_number_not_by_printing_id(): void
    {
        foreach ([['aaaa', 'ffff'], ['ffff', 'aaaa']] as [$idOfA, $idOfB]) {
            $printings = [
                new PrintingToMatch($idOfB, 'ms01-005b', 'V: Streetkid', 'R', 30, 'normal', null, '005B'),
                new PrintingToMatch('cccc', 'ms01-144', 'V: Streetkid', 'IL', 60, 'normal', null, '144'),
                new PrintingToMatch($idOfA, 'ms01-005a', 'V: Streetkid', 'R', 30, 'normal', null, '005A'),
            ];

            $result = $this->matcher()->match($printings, null, [], $this->products(), self::GAME, [6714]);

            $pairs = [];
            foreach ($result->mappings as $mapping) {
                $pairs[$mapping->printingId] = $mapping->productId->toInt();
            }
            self::assertSame(920422, $pairs[$idOfA]);
            self::assertSame(920423, $pairs[$idOfB]);
            self::assertSame(920651, $pairs['cccc']);
        }
    }

    public function test_a_name_group_with_a_product_count_mismatch_gets_nothing(): void
    {
        $printings = array_values(array_filter(
            $this->ms01('normal'),
            static fn (PrintingToMatch $printing): bool => '144' !== $printing->number,
        ));

        $result = $this->matcher()->match($printings, null, [], $this->products(), self::GAME, [6714]);

        $mapped = $this->byNumber($result, 'normal');
        self::assertArrayNotHasKey('005A', $mapped);
        self::assertArrayNotHasKey('005B', $mapped);
        self::assertSame(['001', '141', '002', '142', '004', '143', '025'], array_map(strval(...), array_keys($mapped)));
        self::assertEqualsCanonicalizing(['ms01-005a', 'ms01-005b'], $result->unmatchedCardIds);
    }

    public function test_a_manually_mapped_version_and_its_product_are_left_out(): void
    {
        $printings = $this->ms01('normal');
        $manual = [PriceMapping::manual($this->ids['141 normal'], self::SET, self::GAME, ProductId::fromInt(920648), PriceVariant::Foil, new \DateTimeImmutable('2026-12-30'))];

        $result = $this->matcher()->match($printings, null, $manual, $this->products(), self::GAME, [6714]);

        $mapped = $this->byNumber($result, 'normal');
        self::assertArrayNotHasKey('141', $mapped);
        self::assertSame([920398, PriceVariant::Foil], $mapped['001']);
        self::assertNotContains(920648, array_map(static fn (array $pair): int => $pair[0], $mapped));
        self::assertSame([], $result->unmatchedCardIds);
    }

    public function test_a_manual_link_is_used_even_if_taken(): void
    {
        $link = SetMarketLink::manual(self::SET, 6714);

        $result = $this->matcher()->match($this->ms01('normal'), $link, [], $this->products(), self::GAME, [6714]);

        self::assertSame(6714, $result->expansionId);
        $mapped = $this->byNumber($result, 'normal');
        self::assertSame([905088, PriceVariant::Foil], $mapped['001']);
        self::assertSame([905113, PriceVariant::Normal], $mapped['025']);
    }

    public function test_a_heuristic_link_is_recomputed(): void
    {
        $link = SetMarketLink::heuristic(self::SET, 6714);

        $result = $this->matcher()->match($this->ms01('normal'), $link, [], $this->products(), self::GAME, [6714]);

        self::assertSame(6761, $result->expansionId);
    }

    public function test_without_foil_rarities_every_mapping_reads_the_normal_fields(): void
    {
        $result = (new NameGroupMatcher())->match($this->ms01('beta'), null, [], $this->products(), self::GAME);

        self::assertCount(10, $result->mappings);
        foreach ($result->mappings as $mapping) {
            self::assertSame(PriceVariant::Normal, $mapping->variant);
        }
    }

    public function test_an_expansion_holding_less_than_half_of_the_names_is_not_chosen(): void
    {
        $printings = [
            $this->printing('001', 'Adam Smasher: Ender of Legends', 'E', 'normal'),
            $this->printing('050', 'Unknown Card', 'C', 'normal'),
            $this->printing('051', 'Another Unknown', 'C', 'normal'),
            $this->printing('052', 'Third Unknown', 'C', 'normal'),
        ];

        $result = $this->matcher()->match($printings, null, [], $this->products(), self::GAME);

        self::assertSame(MatchResult::NO_EXPANSION, $result->reason);
    }

    private function matcher(): NameGroupMatcher
    {
        return new NameGroupMatcher(foilRarities: self::FOIL_RARITIES);
    }

    /**
     * The ten MS01 versions of one finish, shuffled, with random printing identifiers.
     *
     * @return list<PrintingToMatch>
     */
    private function ms01(string $finish): array
    {
        $printings = [];
        foreach (self::MS01 as $number => [$name, $rarity]) {
            $printings[] = $this->printing((string) $number, $name, $rarity, $finish);
        }
        shuffle($printings);

        return $printings;
    }

    private function printing(string $number, string $name, string $rarity, string $finish): PrintingToMatch
    {
        $id = bin2hex(random_bytes(8));
        $this->ids[$number.' '.$finish] = $id;

        return new PrintingToMatch($id, 'ms01-'.strtolower($number), $name, $rarity, self::RARITY_ORDER[$rarity], $finish, null, $number);
    }

    /**
     * @return array<string, array{int, PriceVariant}> number => [product, variant], in the order of the versions
     *                                                 declared by the test
     */
    private function byNumber(MatchResult $result, string $finish): array
    {
        $byPrinting = [];
        foreach ($result->mappings as $mapping) {
            $byPrinting[$mapping->printingId] = [$mapping->productId->toInt(), $mapping->variant];
        }
        $pairs = [];
        foreach ($this->ids as $key => $id) {
            [$number, $versionFinish] = explode(' ', $key);
            if ($versionFinish === $finish && isset($byPrinting[$id])) {
                $pairs[$number] = $byPrinting[$id];
            }
        }

        return $pairs;
    }

    /** The real excerpt of the Cardmarket product list of game 23. */
    private function products(): MarketProductRepository
    {
        /** @var array{products: list<array{idProduct: int, name: string, idExpansion: int}>} $file */
        $file = json_decode((string) file_get_contents(__DIR__.'/../../../../Fixtures/cardmarket/cyberpunk/products.json'), true, flags: \JSON_THROW_ON_ERROR);
        $repository = new InMemoryMarketProductRepository();
        $repository->replaceAll(self::GAME, array_map(
            static fn (array $row): MarketProduct => new MarketProduct(self::GAME, ProductId::fromInt($row['idProduct']), $row['name'], $row['idExpansion']),
            $file['products'],
        ));

        return $repository;
    }
}
