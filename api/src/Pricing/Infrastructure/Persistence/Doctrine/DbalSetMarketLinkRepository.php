<?php

declare(strict_types=1);

namespace App\Pricing\Infrastructure\Persistence\Doctrine;

use App\Pricing\Domain\MappingOrigin;
use App\Pricing\Domain\Port\SetMarketLinkRepository;
use App\Pricing\Domain\SetMarketLink;

/**
 * The main group is stored under the edition '' (part of the primary key, which cannot hold a null).
 */
final class DbalSetMarketLinkRepository implements SetMarketLinkRepository
{
    use DbalConnection;

    private const string MAIN = '';

    #[\Override]
    public function get(string $setId, ?string $edition = null): ?SetMarketLink
    {
        $row = $this->connection()->fetchAssociative(
            'SELECT set_id, expansion_id, origin, edition FROM pricing_set_link WHERE set_id = CAST(:set AS uuid) AND edition = :edition',
            ['set' => strtolower($setId), 'edition' => self::column($edition)],
        );

        return false === $row ? null : self::link($row);
    }

    #[\Override]
    public function ofSet(string $setId): array
    {
        // '' (the main group) sorts first.
        $rows = $this->connection()->fetchAllAssociative(
            'SELECT set_id, expansion_id, origin, edition FROM pricing_set_link WHERE set_id = CAST(:set AS uuid) ORDER BY edition COLLATE "C"',
            ['set' => strtolower($setId)],
        );

        return array_map(self::link(...), $rows);
    }

    #[\Override]
    public function remove(string $setId, ?string $edition = null): void
    {
        $this->connection()->executeStatement(
            'DELETE FROM pricing_set_link WHERE set_id = CAST(:set AS uuid) AND edition = :edition',
            ['set' => strtolower($setId), 'edition' => self::column($edition)],
        );
    }

    #[\Override]
    public function save(SetMarketLink $link): void
    {
        $this->connection()->executeStatement(
            'INSERT INTO pricing_set_link (set_id, edition, expansion_id, origin) VALUES (CAST(:set AS uuid), :edition, :expansion, :origin)
             ON CONFLICT (set_id, edition) DO UPDATE SET expansion_id = EXCLUDED.expansion_id, origin = EXCLUDED.origin',
            ['set' => $link->setId(), 'edition' => self::column($link->edition()), 'expansion' => $link->expansionId(), 'origin' => $link->origin()->value],
        );
    }

    private static function column(?string $edition): string
    {
        return null === $edition ? self::MAIN : strtolower($edition);
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function link(array $row): SetMarketLink
    {
        \assert(\is_string($row['set_id']) && \is_int($row['expansion_id']) && \is_string($row['origin']) && \is_string($row['edition']));

        return new SetMarketLink($row['set_id'], $row['expansion_id'], MappingOrigin::from($row['origin']), self::MAIN === $row['edition'] ? null : $row['edition']);
    }
}
