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
     * The Cardmarket expansion holding the most of these English names (distinct names counted); on a tie,
     * the smallest expansion identifier.
     *
     * @param list<string> $names
     *
     * @return array{expansionId: int, matchedNames: int}|null null when no product carries any of the names
     */
    public function bestExpansionFor(string $game, array $names): ?array;

    /**
     * @param list<string> $names
     *
     * @return array<string, list<int>> name => identifiers of the expansion's products with exactly that name,
     *                                  ascending; names without any product are absent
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
