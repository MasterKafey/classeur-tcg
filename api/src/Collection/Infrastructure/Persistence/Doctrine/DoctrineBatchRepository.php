<?php

declare(strict_types=1);

namespace App\Collection\Infrastructure\Persistence\Doctrine;

use App\Collection\Domain\Batch;
use App\Collection\Domain\BatchId;
use App\Collection\Domain\BatchKind;
use App\Collection\Domain\Exception\BatchNotFound;
use App\Collection\Domain\Holding;
use App\Collection\Domain\Language;
use App\Collection\Domain\Movement;
use App\Collection\Domain\MovementId;
use App\Collection\Domain\Port\BatchRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\ParameterType;
use Doctrine\Persistence\ManagerRegistry;

final readonly class DoctrineBatchRepository implements BatchRepository
{
    private const BATCH_COLUMNS = 'id, user_id, kind, set_id, client_request_id, created_at, undone_at, undo_batch_id';
    private const DATE_FORMAT = 'Y-m-d H:i:sP';

    public function __construct(private ManagerRegistry $registry)
    {
    }

    #[\Override]
    public function add(Batch $batch): void
    {
        $connection = $this->connection();
        try {
            // A nested transaction is a savepoint: a refused batch leaves the caller's transaction usable.
            $connection->transactional(static function (Connection $connection) use ($batch): void {
                $connection->executeStatement(
                    'INSERT INTO collection_batch ('.self::BATCH_COLUMNS.') VALUES (:id, :user, :kind, :set, :request, :created, :undone, :undo)',
                    [
                        'id' => $batch->id()->toString(),
                        'user' => $batch->userId(),
                        'kind' => $batch->kind()->value,
                        'set' => $batch->setId(),
                        'request' => $batch->clientRequestId(),
                        'created' => $batch->createdAt()->format(self::DATE_FORMAT),
                        'undone' => $batch->undoneAt()?->format(self::DATE_FORMAT),
                        'undo' => $batch->undoBatchId()?->toString(),
                    ],
                );
                foreach ($batch->movements() as $movement) {
                    $connection->executeStatement(
                        'INSERT INTO collection_movement (id, batch_id, user_id, printing_id, language, requested_delta, applied_delta, at)
                         VALUES (:id, :batch, :user, :printing, :language, :requested, :applied, :at)',
                        [
                            'id' => $movement->id()->toString(),
                            'batch' => $movement->batchId()->toString(),
                            'user' => $movement->userId(),
                            'printing' => $movement->printingId(),
                            'language' => $movement->language()->value,
                            'requested' => $movement->requestedDelta(),
                            'applied' => $movement->appliedDelta(),
                            'at' => $movement->at()->format(self::DATE_FORMAT),
                        ],
                    );
                }
            });
        } catch (UniqueConstraintViolationException $exception) {
            throw new \LogicException('The user already has a batch with this client request identifier.', 0, $exception);
        }
    }

    #[\Override]
    public function get(string $userId, BatchId $id): Batch
    {
        $batches = $this->load('WHERE user_id = :user AND id = :id', ['user' => strtolower($userId), 'id' => $id->toString()]);

        return $batches[0] ?? throw new BatchNotFound();
    }

    #[\Override]
    public function byClientRequestId(string $userId, string $clientRequestId): ?Batch
    {
        return $this->load(
            'WHERE user_id = :user AND client_request_id = :request',
            ['user' => strtolower($userId), 'request' => strtolower($clientRequestId)],
        )[0] ?? null;
    }

    #[\Override]
    public function recent(string $userId, int $limit): array
    {
        return $this->load(
            'WHERE user_id = :user ORDER BY created_at DESC, id DESC LIMIT :limit',
            ['user' => strtolower($userId), 'limit' => $limit],
            ['limit' => ParameterType::INTEGER],
        );
    }

    #[\Override]
    public function allOf(string $userId): array
    {
        return $this->load('WHERE user_id = :user ORDER BY created_at, id', ['user' => strtolower($userId)]);
    }

    #[\Override]
    public function importedQuantities(string $userId): array
    {
        $rows = $this->connection()->fetchAllAssociative(
            'SELECT m.printing_id, m.language, SUM(m.applied_delta) AS quantity
             FROM collection_movement m JOIN collection_batch b ON b.id = m.batch_id
             WHERE b.user_id = :user AND b.kind = :kind
             GROUP BY m.printing_id, m.language',
            ['user' => strtolower($userId), 'kind' => BatchKind::Import->value],
        );
        $quantities = [];
        foreach ($rows as $row) {
            \assert(\is_string($row['printing_id']) && \is_string($row['language']) && is_numeric($row['quantity']));
            $quantities[Holding::keyOf($row['printing_id'], Language::from($row['language']))] = (int) $row['quantity'];
        }

        return $quantities;
    }

    #[\Override]
    public function markUndone(string $userId, BatchId $id, BatchId $undo, \DateTimeImmutable $at): void
    {
        $updated = $this->connection()->executeStatement(
            'UPDATE collection_batch SET undone_at = :at, undo_batch_id = :undo WHERE id = :id AND user_id = :user AND undone_at IS NULL',
            ['id' => $id->toString(), 'user' => strtolower($userId), 'undo' => $undo->toString(), 'at' => $at->format(self::DATE_FORMAT)],
        );
        if (1 !== $updated) {
            throw new \LogicException(\sprintf('The batch %s of the user is unknown or already undone.', $id->toString()));
        }
    }

    #[\Override]
    public function usersWithMovementsOf(string $printingId): array
    {
        /** @var list<string> */
        return $this->connection()->fetchFirstColumn(
            'SELECT DISTINCT user_id FROM collection_movement WHERE printing_id = :printing ORDER BY user_id',
            ['printing' => strtolower($printingId)],
        );
    }

    #[\Override]
    public function moveMovements(string $userId, string $fromPrintingId, string $toPrintingId): void
    {
        $this->connection()->executeStatement(
            'UPDATE collection_movement SET printing_id = :to WHERE user_id = :user AND printing_id = :from',
            ['to' => strtolower($toPrintingId), 'user' => strtolower($userId), 'from' => strtolower($fromPrintingId)],
        );
    }

    #[\Override]
    public function deleteAllOf(string $userId): void
    {
        $connection = $this->connection();
        $connection->transactional(static function (Connection $connection) use ($userId): void {
            $connection->executeStatement('DELETE FROM collection_movement WHERE user_id = :user', ['user' => strtolower($userId)]);
            $connection->executeStatement('DELETE FROM collection_batch WHERE user_id = :user', ['user' => strtolower($userId)]);
        });
    }

    /**
     * Batches matching the clause, in its order, each with its movements in the order they were recorded
     * (movement identifiers are UUID v7, increasing within a batch).
     *
     * @param array<string, mixed>         $parameters
     * @param array<string, ParameterType> $types
     *
     * @return list<Batch>
     */
    private function load(string $clause, array $parameters, array $types = []): array
    {
        $connection = $this->connection();
        $rows = $connection->fetchAllAssociative('SELECT '.self::BATCH_COLUMNS.' FROM collection_batch '.$clause, $parameters, $types);
        if ([] === $rows) {
            return [];
        }

        $movementRows = $connection->fetchAllAssociative(
            'SELECT id, batch_id, user_id, printing_id, language, requested_delta, applied_delta, at
             FROM collection_movement WHERE batch_id IN (:batches) ORDER BY id',
            ['batches' => array_column($rows, 'id')],
            ['batches' => ArrayParameterType::STRING],
        );
        $movements = [];
        foreach ($movementRows as $row) {
            \assert(
                \is_string($row['id']) && \is_string($row['batch_id']) && \is_string($row['user_id'])
                && \is_string($row['printing_id']) && \is_string($row['language'])
                && \is_int($row['requested_delta']) && \is_int($row['applied_delta']) && \is_string($row['at']),
            );
            $movements[$row['batch_id']][] = new Movement(
                MovementId::fromString($row['id']),
                BatchId::fromString($row['batch_id']),
                $row['user_id'],
                $row['printing_id'],
                Language::from($row['language']),
                $row['requested_delta'],
                $row['applied_delta'],
                new \DateTimeImmutable($row['at']),
            );
        }

        return array_map(static function (array $row) use ($movements): Batch {
            \assert(
                \is_string($row['id']) && \is_string($row['user_id']) && \is_string($row['kind'])
                && (null === $row['set_id'] || \is_string($row['set_id']))
                && (null === $row['client_request_id'] || \is_string($row['client_request_id']))
                && \is_string($row['created_at'])
                && (null === $row['undone_at'] || \is_string($row['undone_at']))
                && (null === $row['undo_batch_id'] || \is_string($row['undo_batch_id'])),
            );

            return new Batch(
                BatchId::fromString($row['id']),
                $row['user_id'],
                BatchKind::from($row['kind']),
                $row['set_id'],
                $row['client_request_id'],
                new \DateTimeImmutable($row['created_at']),
                $movements[$row['id']] ?? [],
                null === $row['undone_at'] ? null : new \DateTimeImmutable($row['undone_at']),
                null === $row['undo_batch_id'] ? null : BatchId::fromString($row['undo_batch_id']),
            );
        }, $rows);
    }

    private function connection(): Connection
    {
        $connection = $this->registry->getConnection();
        \assert($connection instanceof Connection);

        return $connection;
    }
}
