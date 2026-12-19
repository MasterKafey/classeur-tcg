<?php

declare(strict_types=1);

namespace App\Collection\Infrastructure\Persistence\Doctrine;

use App\Collection\Domain\FollowedSet;
use App\Collection\Domain\Port\FollowedSetRepository;
use Doctrine\DBAL\Connection;
use Doctrine\Persistence\ManagerRegistry;

final readonly class DoctrineFollowedSetRepository implements FollowedSetRepository
{
    public function __construct(private ManagerRegistry $registry)
    {
    }

    #[\Override]
    public function add(FollowedSet $followedSet): void
    {
        $this->connection()->executeStatement(
            'INSERT INTO collection_followed_set (user_id, set_id, followed_at) VALUES (:user, :set, :at) ON CONFLICT DO NOTHING',
            [
                'user' => $followedSet->userId(),
                'set' => $followedSet->setId(),
                'at' => $followedSet->followedAt()->format('Y-m-d H:i:sP'),
            ],
        );
    }

    #[\Override]
    public function remove(string $userId, string $setId): void
    {
        $this->connection()->executeStatement(
            'DELETE FROM collection_followed_set WHERE user_id = :user AND set_id = :set',
            ['user' => $userId, 'set' => $setId],
        );
    }

    #[\Override]
    public function removeAllForUser(string $userId): void
    {
        $this->connection()->executeStatement('DELETE FROM collection_followed_set WHERE user_id = :user', ['user' => $userId]);
    }

    #[\Override]
    public function isFollowed(string $userId, string $setId): bool
    {
        return (bool) $this->connection()->fetchOne(
            'SELECT EXISTS (SELECT 1 FROM collection_followed_set WHERE user_id = :user AND set_id = :set)',
            ['user' => $userId, 'set' => $setId],
        );
    }

    #[\Override]
    public function countForUser(string $userId): int
    {
        $count = $this->connection()->fetchOne('SELECT COUNT(*) FROM collection_followed_set WHERE user_id = :user', ['user' => $userId]);
        \assert(\is_int($count));

        return $count;
    }

    #[\Override]
    public function listForUser(string $userId): array
    {
        $rows = $this->connection()->fetchAllAssociative(
            'SELECT user_id, set_id, followed_at FROM collection_followed_set WHERE user_id = :user',
            ['user' => $userId],
        );

        return array_map(static function (array $row): FollowedSet {
            \assert(\is_string($row['user_id']) && \is_string($row['set_id']) && \is_string($row['followed_at']));

            return new FollowedSet($row['user_id'], $row['set_id'], new \DateTimeImmutable($row['followed_at']));
        }, $rows);
    }

    private function connection(): Connection
    {
        $connection = $this->registry->getConnection();
        \assert($connection instanceof Connection);

        return $connection;
    }
}
