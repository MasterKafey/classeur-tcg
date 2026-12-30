<?php

declare(strict_types=1);

namespace App\Pricing\Domain\Port;

use App\Pricing\Domain\MarketProduct;

/**
 * The Cardmarket product list of each game (pricing_product).
 */
interface MarketProductRepository
{
    /**
     * Names are compared once normalised (ProductName::key: case, hyphens, punctuation and spaces ignored).
     *
     * The Cardmarket expansion holding the most of these English names (distinct names counted); on a tie,
     * the one whose product count is closest to the number of printings of the set, then the smallest
     * expansion identifier.
     *
     * @param list<string> $names
     * @param int          $printingCount the number of printings handed to the matcher
     *
     * @return array{expansionId: int, matchedNames: int}|null null when no product carries any of the names
     */
    public function bestExpansionFor(string $game, array $names, int $printingCount): ?array;

    /**
     * The Cardmarket expansions holding the most of these English names (distinct names counted, compared once
     * normalised like bestExpansionFor), best first:
     * most names, then the product count closest to the number of printings, then the smallest expansion
     * identifier (the order of bestExpansionFor, which is the first of them).
     *
     * @param list<string> $names
     * @param int          $printingCount the number of printings handed to the matcher
     *
     * @return list<array{expansionId: int, matchedNames: int, productCount: int, sampleNames: list<string>}> the
     *                                                                                                        sample is the names of the 3 first products of the expansion, by identifier
     */
    public function expansionCandidates(string $game, array $names, int $limit, int $printingCount): array;

    /**
     * @return list<array{productId: int, name: string}> every product of the expansion by identifier; empty when
     *                                                   the expansion has none
     */
    public function productsOfExpansion(string $game, int $expansionId): array;

    /**
     * @param list<int> $productIds
     *
     * @return array<int, string> product id => name; identifiers without product are absent
     */
    public function namesOf(string $game, array $productIds): array;

    /**
     * @param list<string> $names
     *
     * @return array<string, list<int>> name => identifiers of the expansion's products with exactly that name,
     *                                  ascending; when it has none, those whose name is the same once
     *                                  normalised (ProductName::key); names without any product are absent
     */
    public function productsOf(string $game, int $expansionId, array $names): array;

    public function exists(string $game, int $productId): bool;

    /**
     * Replaces the whole product list of the game, atomically: on failure the previous list stays.
     *
     * @param iterable<MarketProduct> $products
     *
     * @return int the number of products written
     */
    public function replaceAll(string $game, iterable $products): int;
}
