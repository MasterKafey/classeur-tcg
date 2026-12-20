<?php

declare(strict_types=1);

namespace App\Pricing\Infrastructure\Persistence\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\Persistence\ManagerRegistry;

/**
 * What the Pricing repositories share: the DBAL connection, and the helpers of bulk SQL (the pricing tables are
 * read and upserted in bulk, there is no aggregate to track, hence no ORM here).
 */
trait DbalConnection
{
    /** Rows per multi-row INSERT. */
    private const BATCH_SIZE = 1000;

    private const UUID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';

    public function __construct(private readonly ManagerRegistry $registry)
    {
    }

    private function connection(): Connection
    {
        $connection = $this->registry->getConnection();
        \assert($connection instanceof Connection);

        return $connection;
    }

    /**
     * @param list<string> $ids
     *
     * @return list<string> the well-formed lower-case UUIDs (a malformed identifier cannot match any row)
     */
    private function uuids(array $ids): array
    {
        $uuids = [];
        foreach ($ids as $id) {
            $id = strtolower($id);
            if (1 === preg_match(self::UUID_PATTERN, $id)) {
                $uuids[$id] = $id;
            }
        }

        return array_values($uuids);
    }

    /**
     * @param list<string> $ids UUIDs
     */
    private function uuidArray(array $ids): string
    {
        return '{'.implode(',', $ids).'}';
    }

    /**
     * Inserts the rows with multi-row statements of BATCH_SIZE rows.
     *
     * @param list<string>          $columns
     * @param iterable<list<mixed>> $rows
     * @param string                $suffix  ON CONFLICT clause (or empty)
     * @param array<string, string> $casts   column => SQL type to cast its placeholder to
     *
     * @return int the number of rows the statements affected
     */
    private function insertInBatches(string $table, array $columns, iterable $rows, string $suffix = '', array $casts = []): int
    {
        $placeholder = '('.implode(', ', array_map(
            static fn (string $column): string => isset($casts[$column]) ? 'CAST(? AS '.$casts[$column].')' : '?',
            $columns,
        )).')';
        $head = 'INSERT INTO '.$table.' ('.implode(', ', $columns).') VALUES ';

        $affected = 0;
        $count = 0;
        $parameters = [];
        foreach ($rows as $row) {
            foreach ($row as $value) {
                $parameters[] = $value;
            }
            ++$count;
            if (self::BATCH_SIZE === $count) {
                $affected += (int) $this->connection()->executeStatement($head.implode(', ', array_fill(0, $count, $placeholder)).' '.$suffix, $parameters);
                $count = 0;
                $parameters = [];
            }
        }
        if ($count > 0) {
            $affected += (int) $this->connection()->executeStatement($head.implode(', ', array_fill(0, $count, $placeholder)).' '.$suffix, $parameters);
        }

        return $affected;
    }
}
