<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Persistence\Doctrine;

use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Port\RarityRepository;
use App\Catalog\Domain\Rarity;
use App\Catalog\Domain\RarityCode;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\Persistence\ManagerRegistry;

final readonly class DoctrineRarityRepository implements RarityRepository
{
    public function __construct(private ManagerRegistry $registry)
    {
    }

    /**
     * A generated rarity (X-...) updated without a label of the source (Rarity::unknown() then gives the code as its
     * label) keeps the label it already has.
     */
    #[\Override]
    public function upsertAll(GameCode $game, array $rarities): void
    {
        $connection = $this->connection();

        foreach ($rarities as $rarity) {
            $connection->executeStatement(
                'INSERT INTO catalog_rarity (game, code, label, short_label, sort_order, prestige, quick_aliases, ebay_keyword, quick_hint)
                 VALUES (:game, :code, :label, :short_label, :sort_order, :prestige, :quick_aliases, :ebay_keyword, :quick_hint)
                 ON CONFLICT (game, code) DO UPDATE SET
                     label = CASE WHEN EXCLUDED.code LIKE \'X-%\' AND EXCLUDED.label = EXCLUDED.code THEN catalog_rarity.label ELSE EXCLUDED.label END,
                     short_label = CASE WHEN EXCLUDED.code LIKE \'X-%\' AND EXCLUDED.label = EXCLUDED.code THEN catalog_rarity.short_label ELSE EXCLUDED.short_label END,
                     sort_order = EXCLUDED.sort_order,
                     prestige = EXCLUDED.prestige,
                     quick_aliases = EXCLUDED.quick_aliases,
                     ebay_keyword = EXCLUDED.ebay_keyword,
                     quick_hint = EXCLUDED.quick_hint',
                [
                    'game' => $game->toString(),
                    'code' => $rarity->code->toString(),
                    'label' => $rarity->label,
                    'short_label' => $rarity->shortLabel,
                    'sort_order' => $rarity->sortOrder,
                    'prestige' => $rarity->prestige,
                    'quick_aliases' => $rarity->quickAliases,
                    'ebay_keyword' => $rarity->ebayKeyword,
                    'quick_hint' => $rarity->quickHint,
                ],
                ['sort_order' => ParameterType::INTEGER, 'prestige' => ParameterType::BOOLEAN],
            );
        }
    }

    #[\Override]
    public function ofGame(GameCode $game): array
    {
        /** @var list<array{game: string, code: string, label: string, short_label: string, sort_order: int, prestige: bool, quick_aliases: string, ebay_keyword: string, quick_hint: string|null}> $rows */
        $rows = $this->connection()->fetchAllAssociative(
            'SELECT game, code, label, short_label, sort_order, prestige, quick_aliases, ebay_keyword, quick_hint
             FROM catalog_rarity WHERE game = :game ORDER BY sort_order ASC, code ASC',
            ['game' => $game->toString()],
        );

        return array_map(static fn (array $row): Rarity => new Rarity(
            GameCode::fromString($row['game']),
            RarityCode::fromString($row['code']),
            $row['label'],
            $row['short_label'],
            $row['sort_order'],
            $row['prestige'],
            $row['quick_aliases'],
            $row['ebay_keyword'],
            $row['quick_hint'],
        ), $rows);
    }

    private function connection(): Connection
    {
        $connection = $this->registry->getConnection();
        \assert($connection instanceof Connection);

        return $connection;
    }
}
