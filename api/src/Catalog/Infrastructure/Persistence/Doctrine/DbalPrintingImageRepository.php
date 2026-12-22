<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Persistence\Doctrine;

use App\Catalog\Application\Port\PrintingImageRepository;
use App\Catalog\Domain\PrintingId;
use App\Catalog\Domain\SetId;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\Persistence\ManagerRegistry;

final readonly class DbalPrintingImageRepository implements PrintingImageRepository
{
    public function __construct(private ManagerRegistry $registry)
    {
    }

    #[\Override]
    public function attach(PrintingId $id, string $imageKey): void
    {
        $this->connection()->executeStatement(
            'INSERT INTO catalog_printing_image (printing_id, image_key, attempted_at) VALUES (:id, :key, NULL)
             ON CONFLICT (printing_id) DO UPDATE SET image_key = EXCLUDED.image_key, attempted_at = NULL',
            ['id' => $id->toString(), 'key' => $imageKey],
        );
    }

    #[\Override]
    public function recordAttempt(PrintingId $id, \DateTimeImmutable $at): void
    {
        $this->connection()->executeStatement(
            'INSERT INTO catalog_printing_image (printing_id, image_key, attempted_at) VALUES (:id, NULL, :at)
             ON CONFLICT (printing_id) DO UPDATE SET attempted_at = EXCLUDED.attempted_at',
            ['id' => $id->toString(), 'at' => $at],
            ['at' => 'datetimetz_immutable'],
        );
    }

    #[\Override]
    public function imageKeysOfSet(SetId $set): array
    {
        /** @var list<array{printing_id: string, image_key: string}> $rows */
        $rows = $this->connection()->fetchAllAssociative(
            'SELECT i.printing_id, i.image_key FROM catalog_printing_image i
             JOIN catalog_printing p ON p.id = i.printing_id
             JOIN catalog_card c ON c.id = p.card_id
             WHERE c.set_id = :set AND i.image_key IS NOT NULL',
            ['set' => $set->toString()],
        );

        $keys = [];
        foreach ($rows as $row) {
            $keys[$row['printing_id']] = $row['image_key'];
        }

        return $keys;
    }

    #[\Override]
    public function printingsWithoutImage(SetId $set): array
    {
        /** @var list<string> $ids */
        $ids = $this->connection()->fetchFirstColumn(
            'SELECT p.id FROM catalog_printing p
             JOIN catalog_card c ON c.id = p.card_id
             LEFT JOIN catalog_printing_image i ON i.printing_id = p.id
             WHERE c.set_id = :set AND i.image_key IS NULL
             ORDER BY p.id',
            ['set' => $set->toString()],
        );

        return array_map(PrintingId::fromString(...), $ids);
    }

    #[\Override]
    public function setIdsWithMissingPrintingImages(array $sets, \DateTimeImmutable $staleBefore): array
    {
        $wanted = array_values(array_unique(array_map(static fn (SetId $id): string => $id->toString(), $sets)));
        if ([] === $wanted) {
            return [];
        }

        /** @var list<string> $missing */
        $missing = $this->connection()->fetchFirstColumn(
            "SELECT DISTINCT c.set_id FROM catalog_printing p
             JOIN catalog_card c ON c.id = p.card_id
             JOIN catalog_set s ON s.id = c.set_id
             LEFT JOIN catalog_printing_image i ON i.printing_id = p.id
             WHERE c.set_id IN (:sets) AND s.game = 'yugioh'
               AND i.image_key IS NULL AND (i.printing_id IS NULL OR i.attempted_at IS NULL OR i.attempted_at < :stale_before)",
            ['sets' => $wanted, 'stale_before' => $staleBefore],
            ['sets' => ArrayParameterType::STRING, 'stale_before' => 'datetimetz_immutable'],
        );

        return array_values(array_map(SetId::fromString(...), array_filter($wanted, static fn (string $id): bool => \in_array($id, $missing, true))));
    }

    private function connection(): Connection
    {
        $connection = $this->registry->getConnection();
        \assert($connection instanceof Connection);

        return $connection;
    }
}
