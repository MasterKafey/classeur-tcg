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
        if ([] === $names) {
            return null;
        }

        $row = $this->connection()->fetchAssociative(
            'WITH candidates AS (
                 SELECT expansion_id, COUNT(DISTINCT name) AS matched
                 FROM pricing_product
                 WHERE game = :game AND name IN (:names)
                 GROUP BY expansion_id
             )
             SELECT c.expansion_id, c.matched
             FROM candidates c
             WHERE c.matched = (SELECT MAX(matched) FROM candidates)
             ORDER BY ABS((SELECT COUNT(*) FROM pricing_product p WHERE p.game = :game AND p.expansion_id = c.expansion_id) - :printings) ASC,
                      c.expansion_id ASC
             LIMIT 1',
            ['game' => $game, 'names' => $names, 'printings' => $printingCount],
            ['names' => ArrayParameterType::STRING],
        );

        if (false === $row) {
            return null;
        }
        \assert(\is_int($row['expansion_id']) && \is_int($row['matched']));

        return ['expansionId' => $row['expansion_id'], 'matchedNames' => $row['matched']];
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
