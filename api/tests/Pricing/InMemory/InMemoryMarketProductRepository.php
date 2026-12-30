<?php

declare(strict_types=1);

namespace App\Tests\Pricing\InMemory;

use App\Pricing\Domain\MarketProduct;
use App\Pricing\Domain\Matching\ProductName;
use App\Pricing\Domain\Port\MarketProductRepository;

final class InMemoryMarketProductRepository implements MarketProductRepository
{
    /** @var array<string, array<int, MarketProduct>> game => productId => product */
    private array $products = [];

    #[\Override]
    public function bestExpansionFor(string $game, array $names, int $printingCount): ?array
    {
        $best = $this->expansionCandidates($game, $names, 1, $printingCount)[0] ?? null;

        return null === $best ? null : ['expansionId' => $best['expansionId'], 'matchedNames' => $best['matchedNames']];
    }

    #[\Override]
    public function expansionCandidates(string $game, array $names, int $limit, int $printingCount): array
    {
        /** @var array<string, array<string, true>> $wanted normalised name => names */
        $wanted = [];
        foreach ($names as $name) {
            $key = ProductName::key($name);
            if ('' !== $key) {
                $wanted[$key][$name] = true;
            }
        }
        /** @var array<int, array<string, true>> $matched */
        $matched = [];
        /** @var array<int, array<int, string>> $byExpansion expansion => product id => name */
        $byExpansion = [];
        foreach ($this->products[$game] ?? [] as $product) {
            $byExpansion[$product->expansionId][$product->productId->toInt()] = $product->name;
            foreach (array_keys($wanted[ProductName::key($product->name)] ?? []) as $name) {
                $matched[$product->expansionId][$name] = true;
            }
        }

        $candidates = [];
        foreach ($matched as $expansionId => $found) {
            ksort($byExpansion[$expansionId]);
            $candidates[] = [
                'expansionId' => $expansionId,
                'matchedNames' => \count($found),
                'productCount' => \count($byExpansion[$expansionId]),
                'sampleNames' => \array_slice(array_values($byExpansion[$expansionId]), 0, 3),
            ];
        }
        usort($candidates, static fn (array $a, array $b): int => [$b['matchedNames'], abs($a['productCount'] - $printingCount), $a['expansionId']]
            <=> [$a['matchedNames'], abs($b['productCount'] - $printingCount), $b['expansionId']]);

        return \array_slice($candidates, 0, max(0, $limit));
    }

    #[\Override]
    public function productsOfExpansion(string $game, int $expansionId): array
    {
        $products = [];
        foreach ($this->products[$game] ?? [] as $product) {
            if ($product->expansionId === $expansionId) {
                $products[$product->productId->toInt()] = ['productId' => $product->productId->toInt(), 'name' => $product->name];
            }
        }
        ksort($products);

        return array_values($products);
    }

    #[\Override]
    public function namesOf(string $game, array $productIds): array
    {
        $names = [];
        foreach ($productIds as $productId) {
            if (isset($this->products[$game][$productId])) {
                $names[$productId] = $this->products[$game][$productId]->name;
            }
        }
        ksort($names);

        return $names;
    }

    #[\Override]
    public function productsOf(string $game, int $expansionId, array $names): array
    {
        $exact = [];
        $normalised = [];
        foreach ($this->products[$game] ?? [] as $product) {
            if ($product->expansionId !== $expansionId) {
                continue;
            }
            foreach ($names as $name) {
                if ($product->name === $name) {
                    $exact[$name][] = $product->productId->toInt();
                } elseif (ProductName::same($product->name, $name)) {
                    $normalised[$name][] = $product->productId->toInt();
                }
            }
        }

        $result = [];
        foreach ($names as $name) {
            $ids = $exact[$name] ?? $normalised[$name] ?? [];
            if ([] !== $ids) {
                sort($ids);
                $result[$name] = $ids;
            }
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
