<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Persistence\Doctrine;

use App\Catalog\Application\Port\SetCoverReader;
use App\Catalog\Application\Query\SetCoverView;
use Doctrine\DBAL\Connection;
use Doctrine\Persistence\ManagerRegistry;

final readonly class DbalSetCoverReader implements SetCoverReader
{
    private const MAX_PER_SET = 3;

    public function __construct(private ManagerRegistry $registry)
    {
    }

    #[\Override]
    public function covers(array $setIds, array $ownedPrintingIds): array
    {
        if ([] === $setIds) {
            return [];
        }

        $connection = $this->registry->getConnection();
        \assert($connection instanceof Connection);

        /** @var list<array{set_id: string, id: string, number: string, rarity: string, image_key: string}> $rows */
        $rows = $connection->fetchAllAssociative(
            'SELECT ranked.set_id, ranked.id, ranked.number, ranked.rarity, ranked.image_key
             FROM (
                 SELECT s.id AS set_id, p.id, c.number, p.rarity, COALESCE(i.image_key, c.image_key) AS image_key,
                        ROW_NUMBER() OVER (
                            PARTITION BY s.id
                            ORDER BY (o.id IS NOT NULL) DESC, COALESCE(r.sort_order, 900) DESC, c.number COLLATE "C" ASC, p.id ASC
                        ) AS rank_in_set
                 FROM catalog_printing p
                 JOIN catalog_card c ON c.id = p.card_id
                 JOIN catalog_set s ON s.id = c.set_id
                 LEFT JOIN catalog_rarity r ON r.game = s.game AND r.code = p.rarity
                 LEFT JOIN catalog_printing_image i ON i.printing_id = p.id
                 LEFT JOIN unnest(CAST(:owned AS uuid[])) AS o(id) ON o.id = p.id
                 WHERE s.id = ANY (CAST(:sets AS uuid[])) AND s.status = \'ready\' AND COALESCE(i.image_key, c.image_key) IS NOT NULL
             ) ranked
             WHERE ranked.rank_in_set <= :max
             ORDER BY ranked.set_id, ranked.rank_in_set',
            ['sets' => '{'.implode(',', $setIds).'}', 'owned' => '{'.implode(',', $ownedPrintingIds).'}', 'max' => self::MAX_PER_SET],
        );

        $covers = [];
        foreach ($rows as $row) {
            $covers[$row['set_id']][] = new SetCoverView($row['id'], $row['number'], $row['rarity'], $row['image_key']);
        }

        return $covers;
    }
}
