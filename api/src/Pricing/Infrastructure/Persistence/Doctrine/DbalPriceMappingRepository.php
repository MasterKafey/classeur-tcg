<?php

declare(strict_types=1);

namespace App\Pricing\Infrastructure\Persistence\Doctrine;

use App\Pricing\Domain\MappingOrigin;
use App\Pricing\Domain\Port\PriceMappingRepository;
use App\Pricing\Domain\PriceMapping;
use App\Pricing\Domain\PriceVariant;
use App\Pricing\Domain\ProductId;

final class DbalPriceMappingRepository implements PriceMappingRepository
{
    use DbalConnection;

    private const COLUMNS = 'printing_id, set_id, game, product_id, variant, origin, mapped_at';

    #[\Override]
    public function ofSet(string $setId): array
    {
        return $this->ofSets([$setId]);
    }

    #[\Override]
    public function ofSets(array $setIds): array
    {
        $setIds = $this->uuids($setIds);
        if ([] === $setIds) {
            return [];
        }

        $rows = $this->connection()->fetchAllAssociative(
            'SELECT '.self::COLUMNS.' FROM pricing_mapping WHERE set_id = ANY (CAST(:sets AS uuid[])) ORDER BY printing_id',
            ['sets' => $this->uuidArray($setIds)],
        );

        return array_map($this->hydrate(...), $rows);
    }

    #[\Override]
    public function ofPrinting(string $printingId): ?PriceMapping
    {
        $row = $this->connection()->fetchAssociative(
            'SELECT '.self::COLUMNS.' FROM pricing_mapping WHERE printing_id = CAST(:printing AS uuid)',
            ['printing' => strtolower($printingId)],
        );

        return false === $row ? null : $this->hydrate($row);
    }

    #[\Override]
    public function mappedAmong(array $printingIds): array
    {
        $ids = $this->uuids($printingIds);
        if ([] === $ids) {
            return [];
        }

        $mapped = $this->connection()->fetchFirstColumn(
            'SELECT printing_id FROM pricing_mapping WHERE printing_id = ANY (CAST(:ids AS uuid[]))',
            ['ids' => $this->uuidArray($ids)],
        );

        return array_map(static function (mixed $id): string {
            \assert(\is_string($id));

            return $id;
        }, $mapped);
    }

    #[\Override]
    public function replaceComputed(string $setId, array $mappings): void
    {
        $this->connection()->transactional(function () use ($setId, $mappings): void {
            $this->connection()->executeStatement(
                'DELETE FROM pricing_mapping WHERE set_id = CAST(:set AS uuid) AND origin IN (:heuristic, :exact)',
                ['set' => strtolower($setId), 'heuristic' => MappingOrigin::Heuristic->value, 'exact' => MappingOrigin::Exact->value],
            );
            // A manual mapping of the same printing wins: the computed one is skipped.
            $this->insertInBatches(
                'pricing_mapping',
                ['printing_id', 'set_id', 'game', 'product_id', 'variant', 'origin', 'mapped_at'],
                $this->rows($mappings),
                'ON CONFLICT (printing_id) DO NOTHING',
                ['printing_id' => 'uuid', 'set_id' => 'uuid'],
            );
        });
    }

    #[\Override]
    public function saveManual(PriceMapping $mapping): void
    {
        $this->connection()->executeStatement(
            'INSERT INTO pricing_mapping ('.self::COLUMNS.')
             VALUES (CAST(:printing AS uuid), CAST(:set AS uuid), :game, :product, :variant, :origin, :at)
             ON CONFLICT (printing_id) DO UPDATE SET set_id = EXCLUDED.set_id, game = EXCLUDED.game, product_id = EXCLUDED.product_id,
                variant = EXCLUDED.variant, origin = EXCLUDED.origin, mapped_at = EXCLUDED.mapped_at',
            [
                'printing' => $mapping->printingId(),
                'set' => $mapping->setId(),
                'game' => $mapping->game(),
                'product' => $mapping->productId()->toInt(),
                'variant' => $mapping->variant()->value,
                'origin' => MappingOrigin::Manual->value,
                'at' => $mapping->mappedAt()->format('Y-m-d H:i:sP'),
            ],
        );
    }

    #[\Override]
    public function removeManual(string $printingId): void
    {
        $this->connection()->executeStatement(
            'DELETE FROM pricing_mapping WHERE printing_id = CAST(:printing AS uuid) AND origin = :origin',
            ['printing' => strtolower($printingId), 'origin' => MappingOrigin::Manual->value],
        );
    }

    /**
     * @param list<PriceMapping> $mappings
     *
     * @return \Generator<list<mixed>>
     */
    private function rows(array $mappings): \Generator
    {
        $seen = [];
        foreach ($mappings as $mapping) {
            if (isset($seen[$mapping->printingId()])) {
                continue; // one mapping per printing, the first wins (a multi-row upsert cannot touch a row twice)
            }
            $seen[$mapping->printingId()] = true;
            yield [
                $mapping->printingId(),
                $mapping->setId(),
                $mapping->game(),
                $mapping->productId()->toInt(),
                $mapping->variant()->value,
                $mapping->origin()->value,
                $mapping->mappedAt()->format('Y-m-d H:i:sP'),
            ];
        }
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): PriceMapping
    {
        \assert(
            \is_string($row['printing_id']) && \is_string($row['set_id']) && \is_string($row['game']) && \is_int($row['product_id'])
            && \is_string($row['variant']) && \is_string($row['origin']) && \is_string($row['mapped_at']),
        );

        return new PriceMapping(
            $row['printing_id'],
            $row['set_id'],
            $row['game'],
            ProductId::fromInt($row['product_id']),
            PriceVariant::from($row['variant']),
            MappingOrigin::from($row['origin']),
            new \DateTimeImmutable($row['mapped_at']),
        );
    }
}
