<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Persistence\Doctrine;

use App\Catalog\Domain\Port\RegionalNumberingRepository;
use App\Catalog\Domain\RegionalNumbering;
use App\Catalog\Domain\SetId;
use Doctrine\DBAL\Connection;
use Doctrine\Persistence\ManagerRegistry;

/** One row per set with a numbering, in catalog_set_regional_numbering. */
final readonly class DbalRegionalNumberingRepository implements RegionalNumberingRepository
{
    public function __construct(private ManagerRegistry $registry)
    {
    }

    #[\Override]
    public function of(SetId $set): RegionalNumbering
    {
        $json = $this->connection()->fetchOne('SELECT numbering FROM catalog_set_regional_numbering WHERE set_id = :id', ['id' => $set->toString()]);
        if (!\is_string($json)) {
            return RegionalNumbering::none();
        }

        $numbering = json_decode($json, true, 512, \JSON_THROW_ON_ERROR);
        \assert(\is_array($numbering));

        /** @var array<string, array<string, string>> $numbering */
        return RegionalNumbering::fromArray($numbering);
    }

    #[\Override]
    public function save(SetId $set, RegionalNumbering $numbering): void
    {
        if ($numbering->isEmpty()) {
            $this->connection()->executeStatement('DELETE FROM catalog_set_regional_numbering WHERE set_id = :id', ['id' => $set->toString()]);

            return;
        }

        $this->connection()->executeStatement(
            'INSERT INTO catalog_set_regional_numbering (set_id, numbering) VALUES (:id, :numbering)
             ON CONFLICT (set_id) DO UPDATE SET numbering = EXCLUDED.numbering',
            ['id' => $set->toString(), 'numbering' => json_encode($numbering->toArray(), \JSON_THROW_ON_ERROR)],
        );
    }

    private function connection(): Connection
    {
        $connection = $this->registry->getConnection();
        \assert($connection instanceof Connection);

        return $connection;
    }
}
