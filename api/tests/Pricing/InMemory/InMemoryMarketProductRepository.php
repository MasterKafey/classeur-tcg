<?php

declare(strict_types=1);

namespace App\Tests\Pricing\InMemory;

use App\Pricing\Domain\MarketProduct;
use App\Pricing\Domain\Port\MarketProductRepository;

final class InMemoryMarketProductRepository implements MarketProductRepository
{
    /** @var array<string, array<int, MarketProduct>> game => productId => product */
    private array $products = [];

    #[\Override]
    public function bestExpansionFor(string $game, array $names, int $printingCount): ?array
    {
        $wanted = array_flip($names);
        /** @var array<int, array<string, true>> $matched */
        $matched = [];
        foreach ($this->products[$game] ?? [] as $product) {
            if (isset($wanted[$product->name])) {
                $matched[$product->expansionId][$product->name] = true;
            }
        }

        $sizes = [];
        foreach ($this->products[$game] ?? [] as $product) {
            $sizes[$product->expansionId] = ($sizes[$product->expansionId] ?? 0) + 1;
        }

        $best = null;
        foreach ($matched as $expansionId => $found) {
            $count = \count($found);
            $gap = abs($sizes[$expansionId] - $printingCount);
            if (null === $best
                || $count > $best['matchedNames']
                || ($count === $best['matchedNames'] && ($gap < $best['gap'] || ($gap === $best['gap'] && $expansionId < $best['expansionId'])))) {
                $best = ['expansionId' => $expansionId, 'matchedNames' => $count, 'gap' => $gap];
            }
        }

        return null === $best ? null : ['expansionId' => $best['expansionId'], 'matchedNames' => $best['matchedNames']];
    }

    #[\Override]
    public function productsOf(string $game, int $expansionId, array $names): array
    {
        $wanted = array_flip($names);
        $result = [];
        foreach ($this->products[$game] ?? [] as $product) {
            if ($product->expansionId === $expansionId && isset($wanted[$product->name])) {
                $result[$product->name][] = $product->productId->toInt();
            }
        }
        foreach ($result as &$ids) {
            sort($ids);
        }

        return $result;
    }

    #[\Override]
    public function exists(string $game, int $productId): bool
    {
        return isset($this->products[$game][$productId]);
    }

    #[\Override]
    public function replaceAll(string $game, iterable $products): int
    {
        // Built aside, then swapped: a failure while reading leaves the previous list in place.
        $fresh = [];
        foreach ($products as $product) {
            $fresh[$product->productId->toInt()] = $product;
        }
        $this->products[$game] = $fresh;

        return \count($fresh);
    }
}
