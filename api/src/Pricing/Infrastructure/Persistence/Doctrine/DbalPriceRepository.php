<?php

declare(strict_types=1);

namespace App\Pricing\Infrastructure\Persistence\Doctrine;

use App\Pricing\Domain\DailyPrice;
use App\Pricing\Domain\Port\PriceRepository;
use App\Pricing\Domain\Price;

final class DbalPriceRepository implements PriceRepository
{
    use DbalConnection;

    private const COLUMNS = 'printing_id, date, avg, low, trend, avg1, avg7, avg30';

    #[\Override]
    public function upsertMany(array $prices): void
    {
        $this->connection()->transactional(function () use ($prices): void {
            $this->insertInBatches(
                'pricing_daily_price',
                ['printing_id', 'date', 'avg', 'low', 'trend', 'avg1', 'avg7', 'avg30'],
                $this->rows($prices),
                'ON CONFLICT (printing_id, date) DO UPDATE SET avg = EXCLUDED.avg, low = EXCLUDED.low, trend = EXCLUDED.trend,
                    avg1 = EXCLUDED.avg1, avg7 = EXCLUDED.avg7, avg30 = EXCLUDED.avg30',
                ['printing_id' => 'uuid', 'date' => 'date'],
            );
        });
    }

    #[\Override]
    public function insertMissing(array $prices): int
    {
        // Keyed by (printing, day), the first price of a day kept: no statement inserts a row twice.
        $unique = [];
        foreach ($prices as $price) {
            $unique[$price->printingId.'|'.$price->date->format('Y-m-d')] ??= $price;
        }

        return $this->connection()->transactional(fn (): int => $this->insertInBatches(
            'pricing_daily_price',
            ['printing_id', 'date', 'avg', 'low', 'trend', 'avg1', 'avg7', 'avg30'],
            $this->rows(array_values($unique)),
            'ON CONFLICT (printing_id, date) DO NOTHING',
            ['printing_id' => 'uuid', 'date' => 'date'],
        ));
    }

    #[\Override]
    public function hasPriceOn(array $printingIds, \DateTimeImmutable $date): bool
    {
        $ids = $this->uuids($printingIds);
        if ([] === $ids) {
            return false;
        }

        return (bool) $this->connection()->fetchOne(
            'SELECT EXISTS (SELECT 1 FROM pricing_daily_price WHERE date = CAST(:day AS date) AND printing_id = ANY (CAST(:ids AS uuid[])))',
            ['day' => $date->format('Y-m-d'), 'ids' => $this->uuidArray($ids)],
        );
    }

    #[\Override]
    public function latestFor(array $printingIds): array
    {
        $ids = $this->uuids($printingIds);
        if ([] === $ids) {
            return [];
        }

        $rows = $this->connection()->fetchAllAssociative(
            'SELECT DISTINCT ON (printing_id) '.self::COLUMNS.'
             FROM pricing_daily_price
             WHERE printing_id = ANY (CAST(:ids AS uuid[]))
             ORDER BY printing_id, date DESC',
            ['ids' => $this->uuidArray($ids)],
        );

        $latest = [];
        foreach ($rows as $row) {
            $price = $this->hydrate($row);
            $latest[$price->printingId] = $price;
        }

        return $latest;
    }

    #[\Override]
    public function historyOf(string $printingId, \DateTimeImmutable $since): array
    {
        $rows = $this->connection()->fetchAllAssociative(
            'SELECT '.self::COLUMNS.' FROM pricing_daily_price
             WHERE printing_id = CAST(:printing AS uuid) AND date >= CAST(:since AS date)
             ORDER BY date',
            ['printing' => strtolower($printingId), 'since' => $since->format('Y-m-d')],
        );

        return array_map($this->hydrate(...), $rows);
    }

    #[\Override]
    public function valueHistory(array $quantities, \DateTimeImmutable $since): array
    {
        $ids = [];
        $counts = [];
        foreach ($this->uuidQuantities($quantities) as $id => $quantity) {
            $ids[] = $id;
            $counts[] = $quantity;
        }
        if ([] === $ids) {
            return [];
        }

        // Days: those on which one of the printings has a reference price within the window. Each day, every
        // printing is worth its most recent price at or before that day (carried forward, possibly from before the
        // window); a printing without any price yet, or whose latest price has no reference, does not count. The
        // reference is Price::reference: trend, else avg30, else avg, a stored 0 being no data.
        $rows = $this->connection()->fetchAllAssociative(
            'WITH q AS (
                SELECT * FROM unnest(CAST(:ids AS uuid[]), CAST(:quantities AS bigint[])) AS q(printing_id, quantity)
             ), days AS (
                SELECT DISTINCT p.date
                FROM q JOIN pricing_daily_price p ON p.printing_id = q.printing_id
                WHERE p.date >= CAST(:since AS date) AND COALESCE(NULLIF(p.trend, 0), NULLIF(p.avg30, 0), NULLIF(p.avg, 0)) IS NOT NULL
             )
             SELECT to_char(d.date, \'YYYY-MM-DD\') AS day, COALESCE(SUM(q.quantity * last.reference), 0)::bigint AS value
             FROM days d
             CROSS JOIN q
             LEFT JOIN LATERAL (
                SELECT COALESCE(NULLIF(p.trend, 0), NULLIF(p.avg30, 0), NULLIF(p.avg, 0)) AS reference
                FROM pricing_daily_price p
                WHERE p.printing_id = q.printing_id AND p.date <= d.date
                ORDER BY p.date DESC
                LIMIT 1
             ) last ON true
             GROUP BY d.date
             ORDER BY d.date',
            [
                'ids' => $this->uuidArray($ids),
                'quantities' => '{'.implode(',', $counts).'}',
                'since' => $since->format('Y-m-d'),
            ],
        );

        $history = [];
        foreach ($rows as $row) {
            \assert(\is_string($row['day']) && \is_int($row['value']));
            $history[] = ['date' => $row['day'], 'valueCents' => $row['value']];
        }

        return $history;
    }

    /**
     * @param array<string, int> $quantities
     *
     * @return array<string, int> lower-case well-formed UUID => quantity
     */
    private function uuidQuantities(array $quantities): array
    {
        $valid = array_flip($this->uuids(array_map(strval(...), array_keys($quantities))));
        $result = [];
        foreach ($quantities as $id => $quantity) {
            $id = strtolower((string) $id);
            if (isset($valid[$id])) {
                $result[$id] = $quantity;
            }
        }

        return $result;
    }

    /**
     * @param list<DailyPrice> $prices
     *
     * @return \Generator<list<mixed>>
     */
    private function rows(array $prices): \Generator
    {
        // Keyed by (printing, day): the last price of a day wins, and no statement upserts a row twice.
        $unique = [];
        foreach ($prices as $price) {
            $unique[$price->printingId.'|'.$price->date->format('Y-m-d')] = $price;
        }
        foreach ($unique as $price) {
            yield [
                $price->printingId,
                $price->date->format('Y-m-d'),
                $price->price->avg,
                $price->price->low,
                $price->price->trend,
                $price->price->avg1,
                $price->price->avg7,
                $price->price->avg30,
            ];
        }
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): DailyPrice
    {
        \assert(\is_string($row['printing_id']) && \is_string($row['date']));

        return new DailyPrice(
            $row['printing_id'],
            new \DateTimeImmutable($row['date']),
            new Price(
                $this->nullableInt($row['avg']),
                $this->nullableInt($row['low']),
                $this->nullableInt($row['trend']),
                $this->nullableInt($row['avg1']),
                $this->nullableInt($row['avg7']),
                $this->nullableInt($row['avg30']),
            ),
        );
    }

    private function nullableInt(mixed $value): ?int
    {
        \assert(null === $value || \is_int($value));

        return $value;
    }
}
