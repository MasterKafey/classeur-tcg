<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Persistence\Doctrine;

use App\Catalog\Domain\Port\SetDemandRepository;
use App\Catalog\Domain\SetId;
use Doctrine\DBAL\Connection;
use Doctrine\Persistence\ManagerRegistry;

final readonly class DoctrineSetDemandRepository implements SetDemandRepository
{
    public function __construct(private ManagerRegistry $registry)
    {
    }

    #[\Override]
    public function add(string $userId, SetId $setId): void
    {
        $this->connection()->executeStatement(
            'INSERT INTO catalog_set_demand (user_id, set_id) VALUES (:user, :set) ON CONFLICT DO NOTHING',
            ['user' => $userId, 'set' => $setId->toString()],
        );
    }

    #[\Override]
    public function remove(string $userId, SetId $setId): void
    {
        $this->connection()->executeStatement(
            'DELETE FROM catalog_set_demand WHERE user_id = :user AND set_id = :set',
            ['user' => $userId, 'set' => $setId->toString()],
        );
    }

    #[\Override]
    public function removeAllForUser(string $userId): void
    {
        $this->connection()->executeStatement('DELETE FROM catalog_set_demand WHERE user_id = :user', ['user' => $userId]);
    }

    #[\Override]
    public function hasDemand(SetId $setId): bool
    {
        return (bool) $this->connection()->fetchOne(
            'SELECT EXISTS (SELECT 1 FROM catalog_set_demand WHERE set_id = :set)',
            ['set' => $setId->toString()],
        );
    }

    private function connection(): Connection
    {
        $connection = $this->registry->getConnection();
        \assert($connection instanceof Connection);

        return $connection;
    }
}
