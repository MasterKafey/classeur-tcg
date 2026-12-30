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
use App\Tests\Pricing\InMemory\InMemoryMarketProductRepository;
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

    /**
     * WC4: the European cards (E001 to E003 in the catalogue) are other cards than the North American ones, listed by
     * Cardmarket in the same expansion (1121, products of the 2026-12 catalogue): each is priced under its own name.
     */
    public function test_the_european_cards_of_wc4_are_priced_by_their_own_name(): void
    {
        $products = $this->products(
            [103322, 'Fairy King Truesdale', 1121],
            [104130, 'Cipher Soldier', 1121],
            [105566, 'Slate Warrior', 1121],
            [245514, 'Valkyrion the Magna Warrior', 1121],
            [245515, 'Sinister Serpent', 1121],
            [245516, "Harpie's Feather Duster", 1121],
            [104129, 'Cipher Soldier', 1060],
            [244377, 'Fairy King Truesdale', 1226],
        );

        $result = $this->match([
            $this->printing('p-001', 'c-001', 'Fairy King Truesdale', 'PSCR', 60),
            $this->printing('p-002', 'c-002', 'Cipher Soldier', 'PSCR', 60),
            $this->printing('p-003', 'c-003', 'Slate Warrior', 'PSCR', 60),
            $this->printing('p-e001', 'c-e001', 'Valkyrion the Magna Warrior', 'PSCR', 60),
            $this->printing('p-e002', 'c-e002', 'Sinister Serpent', 'PSCR', 60),
            $this->printing('p-e003', 'c-e003', "Harpie's Feather Duster", 'PSCR', 60),
        ], $products);

        self::assertSame(1121, $result->expansionId);
        self::assertSame(245515, $this->pairs($result)['p-e002']);
        self::assertSame(104130, $this->pairs($result)['p-002']);
        self::assertCount(6, $result->mappings);
        self::assertSame([], $result->unmatchedCardIds);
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

    public function test_names_are_compared_ignoring_case_hyphens_punctuation_and_spaces(): void
    {
        $products = $this->products(
            [11, 'Hyper-Rank-Up-Magic Ultimate Force', 7],
            [12, 'Hyper-Rank-Up-Magic Ultimate Force', 7],
            [13, "dark  magician's rod", 7],
            [14, 'Hyper Rank Up Magic Ultimate Force', 8],
        );

        $result = $this->match([
            $this->printing('p-hr-ur', 'c1', 'Hyper Rank-Up-Magic Ultimate Force', 'UR', 40),
            $this->printing('p-hr-c', 'c1', 'Hyper Rank-Up-Magic Ultimate Force', 'C', 10),
            $this->printing('p-rod', 'c2', "Dark Magician's Rod", 'C', 10),
        ], $products);

        self::assertSame(7, $result->expansionId);
        self::assertSame(['p-hr-c' => 11, 'p-hr-ur' => 12, 'p-rod' => 13], $this->pairs($result));
        self::assertSame([], $result->unmatchedCardIds);
    }

    public function test_two_cards_whose_names_only_differ_by_punctuation_get_no_mapping(): void
    {
        $products = $this->products([1, 'A-B', 7], [2, 'AB', 7], [4, 'Dark Magician', 7]);

        $result = $this->match([
            $this->printing('p-1', 'c1', 'A-B', 'C', 10),
            $this->printing('p-2', 'c9', 'a b', 'C', 10),
            $this->printing('p-dm', 'c2', 'Dark Magician', 'C', 10),
        ], $products);

        self::assertSame(['p-dm' => 4], $this->pairs($result));
        self::assertSame(['c1', 'c9'], $result->unmatchedCardIds);
    }

    public function test_products_of_the_exact_name_are_preferred_to_normalised_ones(): void
    {
        // Two Cardmarket cards whose names differ only by a hyphen: the exact one is the card of the set.
        $products = $this->products([1, 'A-B', 7], [2, 'AB', 7]);

        $result = $this->match([$this->printing('p-1', 'c1', 'A-B', 'C', 10)], $products);

        self::assertSame(['p-1' => 1], $this->pairs($result));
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
     * In-memory products of one game.
     *
     * @param array{int, string, int} ...$rows product identifier, name, expansion identifier
     */
    private function products(array ...$rows): MarketProductRepository
    {
        $repository = new InMemoryMarketProductRepository();
        $repository->replaceAll(self::GAME, array_map(
            static fn (array $row): MarketProduct => new MarketProduct(self::GAME, ProductId::fromInt($row[0]), $row[1], $row[2]),
            $rows,
        ));

        return $repository;
    }

    public function test_tie_prefers_the_expansion_whose_size_matches_the_set(): void
    {
        $rows = [];
        $printings = [];
        for ($i = 1; $i <= 5; ++$i) {
            $rows[] = [$i, 'Card '.$i, 2066];
            $rows[] = [100 + $i, 'Card '.$i, 2067];
            $printings[] = $this->printing('p'.$i, 'c'.$i, 'Card '.$i, 'C', 10);
        }
        for ($i = 1; $i <= 25; ++$i) {
            $rows[] = [200 + $i, 'Other '.$i, 2066];
        }

        $result = $this->match($printings, $this->products(...$rows));

        self::assertSame(2067, $result->expansionId);
    }

    public function test_a_taken_expansion_is_never_chosen_again(): void
    {
        $products = $this->products([1, 'Alpha', 20], [2, 'Alpha', 30]);
        $printings = [$this->printing('p1', 'c1', 'Alpha', 'C', 10)];

        $result = (new NameAndOrderMatcher())->match($printings, null, [], $products, self::GAME, [20]);

        self::assertSame(30, $result->expansionId);
        self::assertSame(['p1' => 2], $this->pairs($result));
        self::assertSame(MatchResult::NO_EXPANSION, (new NameAndOrderMatcher())->match($printings, null, [], $products, self::GAME, [20, 30])->reason);
    }

    public function test_a_perfect_tie_takes_the_smallest_expansion_id(): void
    {
        $products = $this->products([1, 'Alpha', 30], [2, 'Alpha', 20]);

        $result = $this->match([$this->printing('p1', 'c1', 'Alpha', 'C', 10)], $products);

        self::assertSame(20, $result->expansionId);
    }
}
