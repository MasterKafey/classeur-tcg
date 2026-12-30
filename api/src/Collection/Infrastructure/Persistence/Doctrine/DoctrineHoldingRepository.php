<?php

declare(strict_types=1);

namespace App\Collection\Infrastructure\Persistence\Doctrine;

use App\Collection\Domain\Holding;
use App\Collection\Domain\HoldingId;
use App\Collection\Domain\Language;
use App\Collection\Domain\Port\HoldingRepository;
use App\Collection\Domain\SetProgress;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\Persistence\ManagerRegistry;

final readonly class DoctrineHoldingRepository implements HoldingRepository
{
    private const COLUMNS = 'id, user_id, printing_id, language, card_id, set_id, quantity, updated_at';

    public function __construct(private ManagerRegistry $registry)
    {
    }

    #[\Override]
    public function forUpdate(string $userId, array $keys): array
    {
        if ([] === $keys) {
            return [];
        }

        $values = [];
        $parameters = [strtolower($userId)];
        foreach ($keys as [$printingId, $language]) {
            $values[] = '(CAST(? AS uuid), ?)';
            $parameters[] = strtolower($printingId);
            $parameters[] = $language->value;
        }

        $rows = $this->connection()->fetchAllAssociative(
            'SELECT '.self::COLUMNS.' FROM collection_holding WHERE user_id = ? AND (printing_id, language) IN (VALUES '
            .implode(', ', $values).') FOR UPDATE',
            $parameters,
        );

        $holdings = [];
        foreach ($rows as $row) {
            $holding = $this->hydrate($row);
            $holdings[$holding->key()] = $holding;
        }

        return $holdings;
    }

    #[\Override]
    public function save(Holding ...$holdings): void
    {
        $connection = $this->connection();
        try {
            // A nested transaction is a savepoint: a refused holding leaves the caller's transaction usable.
            // Writing the absolute EXCLUDED.quantity loses no update: Holding::apply computed it from a row read with
            // forUpdate (FOR UPDATE) while the caller holds the user's CollectionLock (advisory lock).
            $connection->transactional(static function (Connection $connection) use ($holdings): void {
                foreach ($holdings as $holding) {
                    $connection->executeStatement(
                        'INSERT INTO collection_holding ('.self::COLUMNS.') VALUES (:id, :user, :printing, :language, :card, :set, :quantity, :at)
                         ON CONFLICT (id) DO UPDATE SET quantity = EXCLUDED.quantity, updated_at = EXCLUDED.updated_at',
                        [
                            'id' => $holding->id()->toString(),
                            'user' => $holding->userId(),
                            'printing' => $holding->printingId(),
                            'language' => $holding->language()->value,
                            'card' => $holding->cardId(),
                            'set' => $holding->setId(),
                            'quantity' => $holding->quantity(),
                            'at' => $holding->updatedAt()->format('Y-m-d H:i:sP'),
                        ],
                    );
                }
            });
        } catch (UniqueConstraintViolationException $exception) {
            throw new \LogicException('Another holding already exists for this user, printing and language.', 0, $exception);
        }
    }

    #[\Override]
    public function ofSet(string $userId, string $setId): array
    {
        $rows = $this->connection()->fetchAllAssociative(
            'SELECT '.self::COLUMNS.' FROM collection_holding WHERE user_id = :user AND set_id = :set AND quantity > 0 ORDER BY printing_id, language',
            ['user' => strtolower($userId), 'set' => strtolower($setId)],
        );

        return array_map($this->hydrate(...), $rows);
    }

    #[\Override]
    public function allOf(string $userId): array
    {
        $rows = $this->connection()->fetchAllAssociative(
            'SELECT '.self::COLUMNS.' FROM collection_holding WHERE user_id = :user AND quantity > 0 ORDER BY printing_id, language',
            ['user' => strtolower($userId)],
        );

        return array_map($this->hydrate(...), $rows);
    }

    #[\Override]
    public function progress(string $userId, array $setIds): array
    {
        if ([] === $setIds) {
            return [];
        }

        $progress = [];
        foreach ($setIds as $setId) {
            $progress[$setId] = new SetProgress($setId, 0, 0, 0);
        }

        $rows = $this->connection()->fetchAllAssociative(
            'SELECT set_id, CAST(COUNT(*) AS integer) AS owned_cards, CAST(SUM(copies) AS integer) AS copies,
                    CAST(SUM(copies - 1) AS integer) AS duplicates
             FROM (
                 SELECT set_id, card_id, SUM(quantity) AS copies
                 FROM collection_holding
                 WHERE user_id = :user AND set_id IN (:sets) AND quantity > 0
                 GROUP BY set_id, card_id
             ) AS cards
             GROUP BY set_id',
            ['user' => strtolower($userId), 'sets' => array_map(strtolower(...), $setIds)],
            ['sets' => ArrayParameterType::STRING],
        );

        $requested = array_combine(array_map(strtolower(...), $setIds), $setIds);
        foreach ($rows as $row) {
            \assert(\is_string($row['set_id']) && \is_int($row['owned_cards']) && \is_int($row['copies']) && \is_int($row['duplicates']));
            $setId = $requested[$row['set_id']];
            $progress[$setId] = new SetProgress($setId, $row['owned_cards'], $row['copies'], $row['duplicates']);
        }

        return $progress;
    }

    #[\Override]
    public function ownedCardIds(string $userId, array $setIds): array
    {
        if ([] === $setIds) {
            return [];
        }

        $rows = $this->connection()->fetchAllAssociative(
            'SELECT DISTINCT set_id, card_id FROM collection_holding
             WHERE user_id = :user AND set_id IN (:sets) AND quantity > 0
             ORDER BY set_id, card_id',
            ['user' => strtolower($userId), 'sets' => array_map(strtolower(...), $setIds)],
            ['sets' => ArrayParameterType::STRING],
        );

        $owned = [];
        foreach ($rows as $row) {
            \assert(\is_string($row['set_id']) && \is_string($row['card_id']));
            $owned[$row['set_id']][] = $row['card_id'];
        }

        return $owned;
    }

    #[\Override]
    public function quantitiesByPrinting(string $userId, ?string $setId): array
    {
        $rows = $this->connection()->fetchAllAssociative(
            'SELECT printing_id, set_id, CAST(SUM(quantity) AS integer) AS quantity
             FROM collection_holding
             WHERE user_id = :user AND quantity > 0 AND (CAST(:set AS uuid) IS NULL OR set_id = CAST(:set AS uuid))
             GROUP BY printing_id, set_id
             ORDER BY printing_id',
            ['user' => strtolower($userId), 'set' => null === $setId ? null : strtolower($setId)],
        );

        $quantities = [];
        foreach ($rows as $row) {
            \assert(\is_string($row['printing_id']) && \is_string($row['set_id']) && \is_int($row['quantity']));
            $quantities[$row['printing_id']] = ['setId' => $row['set_id'], 'quantity' => $row['quantity']];
        }

        return $quantities;
    }

    #[\Override]
    public function usersHolding(string $printingId): array
    {
        /** @var list<string> */
        return $this->connection()->fetchFirstColumn(
            'SELECT DISTINCT user_id FROM collection_holding WHERE printing_id = :printing ORDER BY user_id',
            ['printing' => strtolower($printingId)],
        );
    }

    #[\Override]
    public function ofPrinting(string $userId, string $printingId): array
    {
        $rows = $this->connection()->fetchAllAssociative(
            'SELECT '.self::COLUMNS.' FROM collection_holding WHERE user_id = :user AND printing_id = :printing ORDER BY language FOR UPDATE',
            ['user' => strtolower($userId), 'printing' => strtolower($printingId)],
        );

        return array_map($this->hydrate(...), $rows);
    }

    #[\Override]
    public function delete(Holding $holding): void
    {
        $this->connection()->executeStatement('DELETE FROM collection_holding WHERE id = :id', ['id' => $holding->id()->toString()]);
    }

    #[\Override]
    public function deleteAllOf(string $userId): void
    {
        $this->connection()->executeStatement('DELETE FROM collection_holding WHERE user_id = :user', ['user' => strtolower($userId)]);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): Holding
    {
        \assert(
            \is_string($row['id']) && \is_string($row['user_id']) && \is_string($row['printing_id'])
            && \is_string($row['language']) && \is_string($row['card_id']) && \is_string($row['set_id'])
            && \is_int($row['quantity']) && \is_string($row['updated_at']),
        );

        return new Holding(
            HoldingId::fromString($row['id']),
            $row['user_id'],
            $row['printing_id'],
            Language::from($row['language']),
            $row['card_id'],
            $row['set_id'],
            $row['quantity'],
            new \DateTimeImmutable($row['updated_at']),
        );
    }

    private function connection(): Connection
    {
        $connection = $this->registry->getConnection();
        \assert($connection instanceof Connection);

        return $connection;
    }
}
