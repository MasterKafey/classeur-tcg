<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pricing\Domain\Matching;

use App\Pricing\Domain\MarketProduct;
use App\Pricing\Domain\Matching\MatchResult;
use App\Pricing\Domain\Matching\NameAndOrderMatcher;
use App\Pricing\Domain\Matching\PrintingToMatch;
use App\Pricing\Domain\Port\MarketProductRepository;
use App\Pricing\Domain\PriceMapping;
use App\Pricing\Domain\PriceVariant;
use App\Pricing\Domain\ProductId;
use App\Pricing\Domain\SetMarketLink;
use PHPUnit\Framework\TestCase;

final class NameAndOrderMatcherTest extends TestCase
{
    private const GAME = 'yugioh';
    private const SET = 'set-1';

    public function test_correspondance_cardmarket_par_ordre_d_identifiant(): void
    {
        $products = $this->products([120, 'Blue-Eyes', 7], [98, 'Blue-Eyes', 7]);

        $result = $this->match([
            $this->printing('p-scr', 'c1', 'Blue-Eyes', 'SCR', 50),
            $this->printing('p-c', 'c1', 'Blue-Eyes', 'C', 10),
        ], $products);

        self::assertSame(7, $result->expansionId);
        self::assertSame(['p-c' => 98, 'p-scr' => 120], $this->pairs($result));
        self::assertSame([], $result->unmatchedCardIds);
        self::assertNull($result->reason);
        foreach ($result->mappings as $mapping) {
            self::assertSame(PriceVariant::Normal, $mapping->variant);
        }
    }

    public function test_card_with_product_count_mismatch_gets_no_mapping(): void
    {
        $products = $this->products([1, 'Blue-Eyes', 7], [2, 'Blue-Eyes', 7], [3, 'Blue-Eyes', 7], [4, 'Dark Magician', 7]);

        $result = $this->match([
            $this->printing('p-c', 'c1', 'Blue-Eyes', 'C', 10),
            $this->printing('p-scr', 'c1', 'Blue-Eyes', 'SCR', 50),
            $this->printing('p-dm', 'c2', 'Dark Magician', 'C', 10),
        ], $products);

        self::assertSame(['p-dm' => 4], $this->pairs($result));
        self::assertSame(['c1'], $result->unmatchedCardIds);
    }

    public function test_card_without_any_product_is_unmatched(): void
    {
        $products = $this->products([4, 'Dark Magician', 7]);

        $result = $this->match([
            $this->printing('p-dm', 'c2', 'Dark Magician', 'C', 10),
            $this->printing('p-k', 'c3', 'Kuriboh', 'C', 10),
        ], $products);

        self::assertSame(['p-dm' => 4], $this->pairs($result));
        self::assertSame(['c3'], $result->unmatchedCardIds);
    }

    public function test_two_cards_with_the_same_name_get_no_mapping(): void
    {
        $products = $this->products([1, 'Blue-Eyes', 7], [2, 'Blue-Eyes', 7], [4, 'Dark Magician', 7]);

        $result = $this->match([
            $this->printing('p-1', 'c1', 'Blue-Eyes', 'C', 10),
            $this->printing('p-2', 'c9', 'Blue-Eyes', 'C', 10),
            $this->printing('p-dm', 'c2', 'Dark Magician', 'C', 10),
        ], $products);

        self::assertSame(['p-dm' => 4], $this->pairs($result));
        self::assertSame(['c1', 'c9'], $result->unmatchedCardIds);
    }

    public function test_expansion_needs_half_of_the_distinct_names(): void
    {
        $printings = [
            $this->printing('p-a', 'ca', 'A', 'C', 10),
            $this->printing('p-b', 'cb', 'B', 'C', 10),
            $this->printing('p-c', 'cc', 'C', 'C', 10),
            $this->printing('p-d', 'cd', 'D', 'C', 10),
        ];

        $none = $this->match($printings, $this->products([1, 'A', 7], [2, 'Other', 7]));

        self::assertNull($none->expansionId);
        self::assertSame(MatchResult::NO_EXPANSION, $none->reason);
        self::assertSame([], $none->mappings);
        self::assertSame([], $none->unmatchedCardIds);

        $kept = $this->match($printings, $this->products([1, 'A', 7], [2, 'B', 7]));

        self::assertSame(7, $kept->expansionId);
        self::assertNull($kept->reason);
        self::assertSame(['p-a' => 1, 'p-b' => 2], $this->pairs($kept));
        self::assertSame(['cc', 'cd'], $kept->unmatchedCardIds);
    }

    public function test_no_product_at_all_gives_no_expansion(): void
    {
        $result = $this->match([$this->printing('p-a', 'ca', 'A', 'C', 10)], $this->products());

        self::assertSame(MatchResult::NO_EXPANSION, $result->reason);
        self::assertNull($result->expansionId);
        self::assertSame([], $result->mappings);
    }

    public function test_ties_pick_the_smallest_expansion_id(): void
    {
        $products = $this->products([10, 'A', 9], [20, 'A', 5], [30, 'B', 8]);

        $result = $this->match([
            $this->printing('p-a', 'ca', 'A', 'C', 10),
        ], $products);

        self::assertSame(5, $result->expansionId);
        self::assertSame(['p-a' => 20], $this->pairs($result));
    }

    public function test_manual_link_wins_over_the_best_expansion(): void
    {
        $products = $this->products([1, 'A', 7], [2, 'B', 7], [3, 'A', 42]);

        $result = $this->match([
            $this->printing('p-a', 'ca', 'A', 'C', 10),
            $this->printing('p-b', 'cb', 'B', 'C', 10),
        ], $products, SetMarketLink::manual(self::SET, 42));

        self::assertSame(42, $result->expansionId);
        self::assertSame(['p-a' => 3], $this->pairs($result));
        self::assertSame(['cb'], $result->unmatchedCardIds);
    }

    public function test_heuristic_link_is_recomputed(): void
    {
        $products = $this->products([1, 'A', 7], [3, 'A', 42]);

        $result = $this->match([
            $this->printing('p-a', 'ca', 'A', 'C', 10),
        ], $products, SetMarketLink::heuristic(self::SET, 42));

        self::assertSame(7, $result->expansionId);
        self::assertSame(['p-a' => 1], $this->pairs($result));
    }

    public function test_manual_mapping_is_excluded_and_its_product_not_reused(): void
    {
        $products = $this->products([98, 'Blue-Eyes', 7], [120, 'Blue-Eyes', 7]);
        $manual = PriceMapping::manual('p-c', self::SET, self::GAME, ProductId::fromInt(98), PriceVariant::Normal, new \DateTimeImmutable());

        $result = $this->match([
            $this->printing('p-c', 'c1', 'Blue-Eyes', 'C', 10),
            $this->printing('p-scr', 'c1', 'Blue-Eyes', 'SCR', 50),
        ], $products, null, [$manual]);

        self::assertSame(['p-scr' => 120], $this->pairs($result));
        self::assertSame([], $result->unmatchedCardIds);
    }

    public function test_manual_product_is_not_given_to_another_card(): void
    {
        $products = $this->products([5, 'A', 7], [6, 'B', 7]);
        $manual = PriceMapping::manual('p-b', self::SET, self::GAME, ProductId::fromInt(5), PriceVariant::Normal, new \DateTimeImmutable());

        $result = $this->match([
            $this->printing('p-a', 'ca', 'A', 'C', 10),
            $this->printing('p-b', 'cb', 'B', 'C', 10),
        ], $products, null, [$manual]);

        self::assertSame([], $this->pairs($result));
        self::assertSame(['ca'], $result->unmatchedCardIds);
    }

    public function test_card_fully_mapped_by_hand_is_neither_proposed_nor_unmatched(): void
    {
        $products = $this->products([98, 'A', 7]);
        $manual = PriceMapping::manual('p-a', self::SET, self::GAME, ProductId::fromInt(98), PriceVariant::Normal, new \DateTimeImmutable());

        $result = $this->match([$this->printing('p-a', 'ca', 'A', 'C', 10)], $products, null, [$manual]);

        self::assertSame(7, $result->expansionId);
        self::assertSame([], $result->mappings);
        self::assertSame([], $result->unmatchedCardIds);
    }

    public function test_versions_sorted_by_rarity_order_then_code(): void
    {
        $products = $this->products([4, 'A', 7], [1, 'A', 7], [3, 'A', 7], [2, 'A', 7]);

        $result = $this->match([
            $this->printing('p-ur', 'ca', 'A', 'UR', 30),
            $this->printing('p-sr', 'ca', 'A', 'SR', 20),
            $this->printing('p-c', 'ca', 'A', 'C', 10),
            $this->printing('p-r', 'ca', 'A', 'R', 20),
        ], $products);

        self::assertSame(['p-c' => 1, 'p-r' => 2, 'p-sr' => 3, 'p-ur' => 4], $this->pairs($result));
    }

    /**
     * @param list<PrintingToMatch> $printings
     * @param list<PriceMapping>    $manual
     */
    private function match(array $printings, MarketProductRepository $products, ?SetMarketLink $link = null, array $manual = []): MatchResult
    {
        return (new NameAndOrderMatcher())->match($printings, $link, $manual, $products, self::GAME);
    }

    private function printing(string $printingId, string $cardId, string $name, string $rarityCode, int $raritySortOrder): PrintingToMatch
    {
        return new PrintingToMatch($printingId, $cardId, $name, $rarityCode, $raritySortOrder, 'normal');
    }

    /**
     * @return array<string, int> printing identifier => product identifier, sorted by printing identifier
     */
    private function pairs(MatchResult $result): array
    {
        $pairs = [];
        foreach ($result->mappings as $mapping) {
            $pairs[$mapping->printingId] = $mapping->productId->toInt();
        }
        ksort($pairs);

        return $pairs;
    }

    /**
     * In-memory products of one game, enough for the matcher. The shared doubles come with the persistence.
     *
     * @param array{int, string, int} ...$rows product identifier, name, expansion identifier
     */
    private function products(array ...$rows): MarketProductRepository
    {
        $products = array_values(array_map(
            static fn (array $row): MarketProduct => new MarketProduct(self::GAME, ProductId::fromInt($row[0]), $row[1], $row[2]),
            $rows,
        ));

        return new class($products) implements MarketProductRepository {
            /**
             * @param list<MarketProduct> $products
             */
            public function __construct(private array $products)
            {
            }

            public function bestExpansionFor(string $game, array $names): ?array
            {
                $coverage = [];
                foreach ($this->products as $product) {
                    if ($product->game === $game && \in_array($product->name, $names, true)) {
                        $coverage[$product->expansionId][$product->name] = true;
                    }
                }
                ksort($coverage);
                $best = null;
                foreach ($coverage as $expansionId => $matched) {
                    if (null === $best || \count($matched) > $best['matchedNames']) {
                        $best = ['expansionId' => $expansionId, 'matchedNames' => \count($matched)];
                    }
                }

                return $best;
            }

            public function productsOf(string $game, int $expansionId, array $names): array
            {
                $byName = [];
                foreach ($this->products as $product) {
                    if ($product->game === $game && $product->expansionId === $expansionId && \in_array($product->name, $names, true)) {
                        $byName[$product->name][] = $product->productId->toInt();
                    }
                }
                foreach ($byName as $name => $ids) {
                    sort($ids);
                    $byName[$name] = $ids;
                }

                return $byName;
            }

            public function exists(string $game, int $productId): bool
            {
                foreach ($this->products as $product) {
                    if ($product->game === $game && $product->productId->toInt() === $productId) {
                        return true;
                    }
                }

                return false;
            }

            public function replaceAll(string $game, iterable $products): int
            {
                throw new \LogicException('Not needed by the matcher.');
            }
        };
    }
}
