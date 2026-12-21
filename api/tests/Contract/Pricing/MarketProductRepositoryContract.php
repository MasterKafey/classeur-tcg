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
