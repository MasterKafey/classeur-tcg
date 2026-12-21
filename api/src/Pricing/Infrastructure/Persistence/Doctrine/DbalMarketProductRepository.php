<?php

declare(strict_types=1);

namespace App\Pricing\Infrastructure\Persistence\Doctrine;

use App\Pricing\Domain\MarketProduct;
use App\Pricing\Domain\Port\MarketProductRepository;
use Doctrine\DBAL\ArrayParameterType;

final class DbalMarketProductRepository implements MarketProductRepository
{
    use DbalConnection;

    #[\Override]
    public function bestExpansionFor(string $game, array $names, int $printingCount): ?array
    {
        $best = $this->expansionCandidates($game, $names, 1, $printingCount)[0] ?? null;

        return null === $best ? null : ['expansionId' => $best['expansionId'], 'matchedNames' => $best['matchedNames']];
    }

    #[\Override]
    public function expansionCandidates(string $game, array $names, int $limit, int $printingCount): array
    {
        if ([] === $names || $limit <= 0) {
            return [];
        }

        $rows = $this->connection()->fetchAllAssociative(
            'WITH candidates AS (
                 SELECT expansion_id, COUNT(DISTINCT name) AS matched
                 FROM pricing_product
                 WHERE game = :game AND name IN (:names)
                 GROUP BY expansion_id
             )
             SELECT expansion_id, matched, total
             FROM (
                 SELECT c.expansion_id, c.matched,
                        (SELECT COUNT(*) FROM pricing_product p WHERE p.game = :game AND p.expansion_id = c.expansion_id) AS total
                 FROM candidates c
             ) sized
             ORDER BY matched DESC, ABS(total - :printings) ASC, expansion_id ASC
             LIMIT :limit',
            ['game' => $game, 'names' => $names, 'printings' => $printingCount, 'limit' => $limit],
            ['names' => ArrayParameterType::STRING],
        );

        $samples = $this->sampleNames($game, array_values(array_filter(array_column($rows, 'expansion_id'), is_int(...))));
        $candidates = [];
        foreach ($rows as $row) {
            \assert(\is_int($row['expansion_id']) && \is_int($row['matched']) && \is_int($row['total']));
            $candidates[] = [
                'expansionId' => $row['expansion_id'],
                'matchedNames' => $row['matched'],
                'productCount' => $row['total'],
                'sampleNames' => $samples[$row['expansion_id']] ?? [],
            ];
        }

        return $candidates;
    }

    #[\Override]
    public function productsOfExpansion(string $game, int $expansionId): array
    {
        $rows = $this->connection()->fetchAllAssociative(
            'SELECT product_id, name FROM pricing_product WHERE game = :game AND expansion_id = :expansion ORDER BY product_id',
            ['game' => $game, 'expansion' => $expansionId],
        );

        $products = [];
        foreach ($rows as $row) {
            \assert(\is_int($row['product_id']) && \is_string($row['name']));
            $products[] = ['productId' => $row['product_id'], 'name' => $row['name']];
        }

        return $products;
    }

    #[\Override]
    public function namesOf(string $game, array $productIds): array
    {
        if ([] === $productIds) {
            return [];
        }

        $rows = $this->connection()->fetchAllAssociative(
            'SELECT product_id, name FROM pricing_product WHERE game = :game AND product_id IN (:ids)',
            ['game' => $game, 'ids' => $productIds],
            ['ids' => ArrayParameterType::INTEGER],
        );

        $names = [];
        foreach ($rows as $row) {
            \assert(\is_int($row['product_id']) && \is_string($row['name']));
            $names[$row['product_id']] = $row['name'];
        }

        return $names;
    }

    /**
     * @param list<int> $expansionIds
     *
     * @return array<int, list<string>> expansion => names of its 3 first products, by identifier
     */
    private function sampleNames(string $game, array $expansionIds): array
    {
        if ([] === $expansionIds) {
            return [];
        }

        $rows = $this->connection()->fetchAllAssociative(
            'SELECT expansion_id, name FROM (
                 SELECT expansion_id, name, product_id,
                        ROW_NUMBER() OVER (PARTITION BY expansion_id ORDER BY product_id) AS position
                 FROM pricing_product
                 WHERE game = :game AND expansion_id IN (:expansions)
             ) ranked
             WHERE position <= 3
             ORDER BY expansion_id, product_id',
            ['game' => $game, 'expansions' => $expansionIds],
            ['expansions' => ArrayParameterType::INTEGER],
        );

        $samples = [];
        foreach ($rows as $row) {
            \assert(\is_int($row['expansion_id']) && \is_string($row['name']));
            $samples[$row['expansion_id']][] = $row['name'];
        }

        return $samples;
    }

    #[\Override]
    public function productsOf(string $game, int $expansionId, array $names): array
    {
        if ([] === $names) {
            return [];
        }

        $rows = $this->connection()->fetchAllAssociative(
            'SELECT name, product_id FROM pricing_product
             WHERE game = :game AND expansion_id = :expansion AND name IN (:names)
             ORDER BY product_id',
            ['game' => $game, 'expansion' => $expansionId, 'names' => $names],
            ['names' => ArrayParameterType::STRING],
        );

        $products = [];
        foreach ($rows as $row) {
            \assert(\is_string($row['name']) && \is_int($row['product_id']));
            $products[$row['name']][] = $row['product_id'];
        }

        return $products;
    }

    #[\Override]
    public function exists(string $game, int $productId): bool
    {
        return (bool) $this->connection()->fetchOne(
            'SELECT EXISTS (SELECT 1 FROM pricing_product WHERE game = :game AND product_id = :product)',
            ['game' => $game, 'product' => $productId],
        );
    }

    #[\Override]
    public function replaceAll(string $game, iterable $products): int
    {
        return $this->connection()->transactional(function () use ($game, $products): int {
            $this->connection()->executeStatement('DELETE FROM pricing_product WHERE game = :game', ['game' => $game]);
            $this->insertInBatches(
                'pricing_product',
                ['game', 'product_id', 'name', 'expansion_id'],
                $this->rows($game, $products),
                'ON CONFLICT (game, product_id) DO UPDATE SET name = EXCLUDED.name, expansion_id = EXCLUDED.expansion_id',
            );

            $count = $this->connection()->fetchOne('SELECT COUNT(*) FROM pricing_product WHERE game = :game', ['game' => $game]);
            \assert(\is_int($count));

            return $count;
        });
    }

    /**
     * @param iterable<MarketProduct> $products
     *
     * @return \Generator<list<mixed>>
     */
    private function rows(string $game, iterable $products): \Generator
    {
        // A product listed twice inside one INSERT would make the upsert touch a row twice: the last one wins.
        $batch = [];
        foreach ($products as $product) {
            $batch[$product->productId->toInt()] = [$game, $product->productId->toInt(), $product->name, $product->expansionId];
            if (self::BATCH_SIZE === \count($batch)) {
                yield from $batch;
                $batch = [];
            }
        }
        yield from $batch;
    }
}
