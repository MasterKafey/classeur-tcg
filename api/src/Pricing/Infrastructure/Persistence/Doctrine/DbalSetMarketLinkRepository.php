<?php

declare(strict_types=1);

namespace App\Pricing\Infrastructure\Persistence\Doctrine;

use App\Pricing\Domain\MappingOrigin;
use App\Pricing\Domain\Port\SetMarketLinkRepository;
use App\Pricing\Domain\SetMarketLink;

final class DbalSetMarketLinkRepository implements SetMarketLinkRepository
{
    use DbalConnection;

    #[\Override]
    public function get(string $setId): ?SetMarketLink
    {
        $row = $this->connection()->fetchAssociative(
            'SELECT set_id, expansion_id, origin FROM pricing_set_link WHERE set_id = CAST(:set AS uuid)',
            ['set' => strtolower($setId)],
        );

        if (false === $row) {
            return null;
        }
        \assert(\is_string($row['set_id']) && \is_int($row['expansion_id']) && \is_string($row['origin']));

        return new SetMarketLink($row['set_id'], $row['expansion_id'], MappingOrigin::from($row['origin']));
    }

    #[\Override]
    public function remove(string $setId): void
    {
        $this->connection()->executeStatement(
            'DELETE FROM pricing_set_link WHERE set_id = CAST(:set AS uuid)',
            ['set' => strtolower($setId)],
        );
    }

    #[\Override]
    public function save(SetMarketLink $link): void
    {
        $this->connection()->executeStatement(
            'INSERT INTO pricing_set_link (set_id, expansion_id, origin) VALUES (CAST(:set AS uuid), :expansion, :origin)
             ON CONFLICT (set_id) DO UPDATE SET expansion_id = EXCLUDED.expansion_id, origin = EXCLUDED.origin',
            ['set' => $link->setId(), 'expansion' => $link->expansionId(), 'origin' => $link->origin()->value],
        );
    }
}
