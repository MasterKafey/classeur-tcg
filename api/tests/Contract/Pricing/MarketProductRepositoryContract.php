<?php

declare(strict_types=1);

namespace App\Tests\Contract\Pricing;

use App\Pricing\Domain\MarketProduct;
use App\Pricing\Domain\Port\MarketProductRepository;
use App\Pricing\Domain\ProductId;

/**
 * Behaviour every MarketProductRepository implementation must honour (in-memory and DBAL alike).
 */
trait MarketProductRepositoryContract
{
    abstract protected function products(): MarketProductRepository;

    public function test_best_expansion_for_picks_the_expansion_with_most_distinct_names(): void
    {
        $repository = $this->products();
        $repository->replaceAll('yugioh', [
            $this->product(1, 'Alpha', 10),
            $this->product(2, 'Beta', 10),
            $this->product(3, 'Alpha', 20),
            $this->product(4, 'Alpha', 20),
            $this->product(5, 'Alpha', 20),
        ]);

        // Expansion 20 holds three products named Alpha but only one distinct name: 10 wins with two.
        self::assertSame(['expansionId' => 10, 'matchedNames' => 2], $repository->bestExpansionFor('yugioh', ['Alpha', 'Beta', 'Missing'], 3));
    }

    public function test_best_expansion_for_breaks_a_tie_with_the_smallest_expansion_id(): void
    {
        $repository = $this->products();
        $repository->replaceAll('yugioh', [
            $this->product(1, 'Alpha', 30),
            $this->product(2, 'Beta', 30),
            $this->product(3, 'Alpha', 20),
            $this->product(4, 'Beta', 20),
            $this->product(5, 'Alpha', 40),
        ]);

        self::assertSame(['expansionId' => 20, 'matchedNames' => 2], $repository->bestExpansionFor('yugioh', ['Alpha', 'Beta'], 2));
    }

    public function test_best_expansion_for_breaks_a_tie_with_the_product_count_closest_to_the_printing_count(): void
    {
        $repository = $this->products();
        $products = [$this->product(1, 'Alpha', 10), $this->product(2, 'Beta', 10)];
        for ($id = 10; $id < 38; ++$id) {
            $products[] = $this->product($id, 'Filler '.$id, 10);
        }
        $products[] = $this->product(3, 'Alpha', 20);
        $products[] = $this->product(4, 'Beta', 20);
        $products[] = $this->product(5, 'Gamma', 20);
        $repository->replaceAll('yugioh', $products);

        // Both hold the two names; expansion 20 has 3 products, expansion 10 has 30: 20 is closer to 2 versions.
        self::assertSame(['expansionId' => 20, 'matchedNames' => 2], $repository->bestExpansionFor('yugioh', ['Alpha', 'Beta'], 2));
        // A set of 30 versions is closer to expansion 10.
        self::assertSame(['expansionId' => 10, 'matchedNames' => 2], $repository->bestExpansionFor('yugioh', ['Alpha', 'Beta'], 30));
    }

    public function test_best_expansion_for_is_null_without_match_and_scoped_to_the_game(): void
    {
        $repository = $this->products();
        $repository->replaceAll('yugioh', [$this->product(1, 'Alpha', 10)]);
        $repository->replaceAll('magic', [$this->product(1, 'Beta', 99, 'magic')]);

        self::assertNull($repository->bestExpansionFor('yugioh', ['Nothing'], 1));
        self::assertNull($repository->bestExpansionFor('yugioh', [], 1));
        self::assertNull($repository->bestExpansionFor('yugioh', ['Beta'], 1));
        self::assertSame(['expansionId' => 99, 'matchedNames' => 1], $repository->bestExpansionFor('magic', ['Beta'], 1));
    }

    public function test_best_expansion_for_compares_names_ignoring_case_hyphens_punctuation_and_spaces(): void
    {
        $repository = $this->products();
        $repository->replaceAll('yugioh', [
            $this->product(1, 'Hyper-Rank-Up-Magic Ultimate Force', 10),
            $this->product(2, "dark  magician's rod", 10),
            $this->product(3, 'Alpha', 20),
            $this->product(4, 'Alpha', 10),
            $this->product(5, '!!!', 30),
        ]);

        self::assertSame(
            ['expansionId' => 10, 'matchedNames' => 3],
            $repository->bestExpansionFor('yugioh', ['Hyper Rank-Up-Magic Ultimate Force', "Dark Magician's Rod", 'Alpha'], 3),
        );
        self::assertSame([10, 20], array_column($repository->expansionCandidates('yugioh', ['HYPER RANK UP MAGIC ULTIMATE FORCE', 'Alpha'], 5, 2), 'expansionId'));
        self::assertNull($repository->bestExpansionFor('yugioh', ['???'], 1), 'a name without letters nor digits matches no other name');
    }

    public function test_expansion_candidates_are_ordered_like_the_best_expansion_and_limited(): void
    {
        $repository = $this->products();
        $products = [$this->product(1, 'Alpha', 10), $this->product(2, 'Beta', 10)];
        for ($id = 10; $id < 38; ++$id) {
            $products[] = $this->product($id, 'Filler '.$id, 10);
        }
        $products[] = $this->product(3, 'Alpha', 20);
        $products[] = $this->product(4, 'Beta', 20);
        $products[] = $this->product(5, 'Gamma', 20);
        $products[] = $this->product(6, 'Alpha', 5);
        $products[] = $this->product(8, 'Alpha', 30);
        $products[] = $this->product(7, 'Beta', 30);
        $products[] = $this->product(9, 'Zeta', 30);
        $products[] = $this->product(60, 'Alpha', 40);
        $repository->replaceAll('yugioh', $products);

        $candidates = $repository->expansionCandidates('yugioh', ['Alpha', 'Beta'], 10, 2);

        self::assertSame([20, 30, 10, 5, 40], array_column($candidates, 'expansionId'));
        self::assertSame(
            ['expansionId' => 30, 'matchedNames' => 2, 'productCount' => 3, 'sampleNames' => ['Beta', 'Alpha', 'Zeta']],
            $candidates[1],
        );
        self::assertSame(['expansionId' => 5, 'matchedNames' => 1, 'productCount' => 1, 'sampleNames' => ['Alpha']], $candidates[3]);
        self::assertSame([20, 30], array_column($repository->expansionCandidates('yugioh', ['Alpha', 'Beta'], 2, 2), 'expansionId'));
        self::assertSame($repository->bestExpansionFor('yugioh', ['Alpha', 'Beta'], 2)['expansionId'] ?? null, $candidates[0]['expansionId']);
        self::assertSame([], $repository->expansionCandidates('yugioh', [], 5, 2));
        self::assertSame([], $repository->expansionCandidates('magic', ['Alpha'], 5, 2));
    }

    public function test_sample_names_are_the_three_first_by_product_id(): void
    {
        $repository = $this->products();
        $repository->replaceAll('yugioh', [
            $this->product(4, 'D', 10),
            $this->product(1, 'A', 10),
            $this->product(3, 'C', 10),
            $this->product(2, 'B', 10),
        ]);

        self::assertSame(
            [['expansionId' => 10, 'matchedNames' => 1, 'productCount' => 4, 'sampleNames' => ['A', 'B', 'C']]],
            $repository->expansionCandidates('yugioh', ['D'], 5, 4),
        );
    }

    public function test_products_of_expansion_are_sorted_by_id_and_empty_when_unknown(): void
    {
        $repository = $this->products();
        $repository->replaceAll('yugioh', [
            $this->product(9, 'Alpha', 10),
            $this->product(3, 'Beta', 10),
            $this->product(4, 'Gamma', 11),
        ]);

        self::assertSame([['productId' => 3, 'name' => 'Beta'], ['productId' => 9, 'name' => 'Alpha']], $repository->productsOfExpansion('yugioh', 10));
        self::assertSame([], $repository->productsOfExpansion('yugioh', 99));
        self::assertSame([], $repository->productsOfExpansion('magic', 10));
    }

    public function test_names_of_returns_the_names_by_product_id_scoped_to_the_game(): void
    {
        $repository = $this->products();
        $repository->replaceAll('yugioh', [$this->product(1, 'Alpha', 10), $this->product(2, 'Beta', 10)]);
        $repository->replaceAll('magic', [$this->product(3, 'Other', 5, 'magic')]);

        self::assertSame([1 => 'Alpha', 2 => 'Beta'], $repository->namesOf('yugioh', [2, 1, 3, 99]));
        self::assertSame([], $repository->namesOf('yugioh', []));
    }

    public function test_products_of_is_sorted_by_id_and_omits_names_without_product(): void
    {
        $repository = $this->products();
        $repository->replaceAll('yugioh', [
            $this->product(9, 'Alpha', 10),
            $this->product(3, 'Alpha', 10),
            $this->product(5, 'Alpha', 10),
            $this->product(4, 'Alpha', 11),
            $this->product(7, 'Beta', 10),
        ]);

        self::assertSame(
            ['Alpha' => [3, 5, 9], 'Beta' => [7]],
            $repository->productsOf('yugioh', 10, ['Alpha', 'Beta', 'Gamma']),
        );
        self::assertSame([], $repository->productsOf('yugioh', 10, []));
        self::assertSame([], $repository->productsOf('yugioh', 12, ['Alpha']));
    }

    public function test_products_of_matches_normalised_names_but_prefers_the_exact_name(): void
    {
        $repository = $this->products();
        $repository->replaceAll('yugioh', [
            $this->product(1, 'A-B', 10),
            $this->product(2, 'AB', 10),
            $this->product(3, 'Hyper-Rank-Up-Magic Ultimate Force', 10),
            $this->product(4, 'hyper rank up magic ultimate force', 10),
            $this->product(5, 'Hyper Rank-Up-Magic Ultimate Force', 11),
            $this->product(6, '!!!', 10),
            $this->product(7, 'ÉLAN Vital', 10),
        ]);

        self::assertSame(
            ['A-B' => [1], 'Hyper Rank-Up-Magic Ultimate Force' => [3, 4]],
            $repository->productsOf('yugioh', 10, ['A-B', 'Hyper Rank-Up-Magic Ultimate Force', 'Missing', '???']),
        );
        self::assertSame(['a b' => [1, 2]], $repository->productsOf('yugioh', 10, ['a b']), 'no exact name: every normalised one');
        self::assertSame(['élan-vital' => [7]], $repository->productsOf('yugioh', 10, ['élan-vital']), 'accented letters are kept and lowered');
    }

    public function test_exists_is_scoped_to_the_game(): void
    {
        $repository = $this->products();
        $repository->replaceAll('yugioh', [$this->product(1, 'Alpha', 10)]);

        self::assertTrue($repository->exists('yugioh', 1));
        self::assertFalse($repository->exists('yugioh', 2));
        self::assertFalse($repository->exists('magic', 1));
    }

    public function test_replace_all_replaces_the_list_of_the_game_only_and_counts_it(): void
    {
        $repository = $this->products();
        $repository->replaceAll('yugioh', [$this->product(1, 'Alpha', 10), $this->product(2, 'Beta', 10)]);
        $repository->replaceAll('magic', [$this->product(1, 'Other', 5, 'magic')]);

        $written = $repository->replaceAll('yugioh', [$this->product(3, 'Gamma', 11)]);

        self::assertSame(1, $written);
        self::assertFalse($repository->exists('yugioh', 1));
        self::assertTrue($repository->exists('yugioh', 3));
        self::assertTrue($repository->exists('magic', 1));
    }

    public function test_replace_all_writes_more_than_one_batch(): void
    {
        $repository = $this->products();
        $products = [];
        for ($id = 1; $id <= 2500; ++$id) {
            $products[] = $this->product($id, 'Card '.$id, 1 + intdiv($id, 1000));
        }

        self::assertSame(2500, $repository->replaceAll('yugioh', $products));
        self::assertTrue($repository->exists('yugioh', 2500));
        self::assertSame([2000], $repository->productsOf('yugioh', 3, ['Card 2000'])['Card 2000']);
    }

    public function test_a_failure_in_the_middle_of_replace_all_keeps_the_previous_list(): void
    {
        $repository = $this->products();
        $repository->replaceAll('yugioh', [$this->product(1, 'Alpha', 10)]);

        $failing = (function (): \Generator {
            yield $this->product(2, 'Beta', 10);
            yield $this->product(3, 'Gamma', 10);
            throw new \RuntimeException('stream broken');
        })();

        try {
            $repository->replaceAll('yugioh', $failing);
            self::fail('The exception must propagate.');
        } catch (\RuntimeException $exception) {
            self::assertSame('stream broken', $exception->getMessage());
        }

        self::assertTrue($repository->exists('yugioh', 1));
        self::assertFalse($repository->exists('yugioh', 2));
        self::assertFalse($repository->exists('yugioh', 3));
    }

    private function product(int $id, string $name, int $expansionId, string $game = 'yugioh'): MarketProduct
    {
        return new MarketProduct($game, ProductId::fromInt($id), $name, $expansionId);
    }
}
