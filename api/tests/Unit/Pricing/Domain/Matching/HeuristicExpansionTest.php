<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pricing\Domain\Matching;

use App\Pricing\Domain\MarketProduct;
use App\Pricing\Domain\Matching\HeuristicExpansion;
use App\Pricing\Domain\ProductId;
use App\Tests\Pricing\InMemory\InMemoryMarketProductRepository;
use PHPUnit\Framework\TestCase;

final class HeuristicExpansionTest extends TestCase
{
    private const GAME = 'demo';

    public function test_without_taken_expansion_the_result_is_the_best_expansion(): void
    {
        // 2066 holds the most names; 2067 would win on size alone.
        $products = $this->products([1, 'Alpha', 2066], [2, 'Beta', 2066], [3, 'Alpha', 2067], [4, 'Other', 2066]);

        self::assertSame(
            $products->bestExpansionFor(self::GAME, ['Alpha', 'Beta'], 2)['expansionId'] ?? null,
            HeuristicExpansion::choose($products, self::GAME, ['Alpha', 'Beta'], 2, []),
        );
        self::assertSame(2066, HeuristicExpansion::choose($products, self::GAME, ['Alpha', 'Beta'], 2, []));
    }

    public function test_a_taken_expansion_gives_way_to_the_next_one(): void
    {
        $products = $this->products([1, 'Alpha', 200], [2, 'Beta', 200], [3, 'Alpha', 100], [4, 'Beta', 100]);

        self::assertSame(100, HeuristicExpansion::choose($products, self::GAME, ['Alpha', 'Beta'], 2, []));
        self::assertSame(200, HeuristicExpansion::choose($products, self::GAME, ['Alpha', 'Beta'], 2, [100]));
    }

    public function test_the_remaining_expansion_needs_half_of_the_names(): void
    {
        $products = $this->products([1, 'Alpha', 100], [2, 'Beta', 100], [3, 'Gamma', 100], [4, 'Delta', 100], [5, 'Alpha', 200]);

        // 200 holds 1 name of 4, under the threshold of 2.
        self::assertNull(HeuristicExpansion::choose($products, self::GAME, ['Alpha', 'Beta', 'Gamma', 'Delta'], 4, [100]));
    }

    public function test_no_name_gives_no_expansion(): void
    {
        self::assertNull(HeuristicExpansion::choose($this->products([1, 'Alpha', 100]), self::GAME, [], 0, []));
    }

    public function test_a_pair_is_present_when_two_expansions_hold_half_of_the_names(): void
    {
        $products = $this->products([1, 'Alpha', 100], [2, 'Beta', 100], [3, 'Alpha', 200], [4, 'Beta', 200]);

        self::assertTrue(HeuristicExpansion::pairIsPresent($products, self::GAME, ['Alpha', 'Beta'], 2));
    }

    public function test_a_single_expansion_is_not_a_pair(): void
    {
        $products = $this->products([1, 'Alpha', 100], [2, 'Beta', 100]);

        self::assertFalse(HeuristicExpansion::pairIsPresent($products, self::GAME, ['Alpha', 'Beta'], 2));
        self::assertFalse(HeuristicExpansion::pairIsPresent($products, self::GAME, [], 0));
    }

    public function test_a_second_expansion_under_the_threshold_is_not_a_pair(): void
    {
        $products = $this->products([1, 'Alpha', 100], [2, 'Beta', 100], [3, 'Gamma', 100], [4, 'Delta', 100], [5, 'Alpha', 200]);

        self::assertFalse(HeuristicExpansion::pairIsPresent($products, self::GAME, ['Alpha', 'Beta', 'Gamma', 'Delta'], 4));
    }

    /**
     * @param array{int, string, int} ...$rows product identifier, name, expansion identifier
     */
    private function products(array ...$rows): InMemoryMarketProductRepository
    {
        $repository = new InMemoryMarketProductRepository();
        $repository->replaceAll(self::GAME, array_map(
            static fn (array $row): MarketProduct => new MarketProduct(self::GAME, ProductId::fromInt($row[0]), $row[1], $row[2]),
            $rows,
        ));

        return $repository;
    }
}
