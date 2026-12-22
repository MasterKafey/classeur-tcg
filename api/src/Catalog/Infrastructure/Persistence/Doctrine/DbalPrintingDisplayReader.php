<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Persistence\Doctrine;

use App\Catalog\Application\Port\PrintingDisplayReader;
use App\Catalog\Application\Query\PrintingDisplayView;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\Persistence\ManagerRegistry;

final readonly class DbalPrintingDisplayReader implements PrintingDisplayReader
{
    public function __construct(private ManagerRegistry $registry)
    {
    }

    #[\Override]
    public function displays(array $ids): array
    {
        $wanted = array_values(array_unique(array_map(static fn ($id): string => $id->toString(), $ids)));
        if ([] === $wanted) {
            return [];
        }

        $connection = $this->registry->getConnection();
        \assert($connection instanceof Connection);

        /** @var list<array{id: string, card_id: string, set_id: string, set_code: string, set_name: string, game: string, number: string, names: string, rarity: string, sort_order: int|string, image_key: string|null}> $rows */
        $rows = $connection->fetchAllAssociative(
            'SELECT p.id, p.card_id, c.set_id, s.code AS set_code, s.name AS set_name, s.game, c.number, c.names, p.rarity,
                    COALESCE(r.sort_order, 900) AS sort_order, COALESCE(i.image_key, c.image_key) AS image_key
             FROM catalog_printing p
             JOIN catalog_card c ON c.id = p.card_id
             JOIN catalog_set s ON s.id = c.set_id
             LEFT JOIN catalog_rarity r ON r.game = s.game AND r.code = p.rarity
             LEFT JOIN catalog_printing_image i ON i.printing_id = p.id
             WHERE p.id IN (:ids)',
            ['ids' => $wanted],
            ['ids' => ArrayParameterType::STRING],
        );

        $views = [];
        foreach ($rows as $row) {
            /** @var array<string, string> $names */
            $names = json_decode($row['names'], true, flags: \JSON_THROW_ON_ERROR);
            $views[$row['id']] = new PrintingDisplayView(
                $row['id'],
                $row['card_id'],
                $row['set_id'],
                $row['set_code'],
                $row['set_name'],
                $row['game'],
                $row['number'],
                $names,
                $row['rarity'],
                (int) $row['sort_order'],
                $row['image_key'],
            );
        }

        return $views;
    }
}
