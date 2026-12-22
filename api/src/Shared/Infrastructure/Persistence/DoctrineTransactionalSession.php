<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Persistence;

use App\Shared\Application\TransactionalSession;
use Doctrine\DBAL\Connection;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Log\LoggerInterface;

/**
 * A DBAL transaction plus a PostgreSQL transaction-scoped advisory lock, released on commit or rollback.
 *
 * The EntityManager is deliberately not closed on failure (as wrapInTransaction() would do): a business rule
 * violation raised inside the work is an ordinary outcome, and the request must be able to keep using it.
 * A failing rollback is logged and never hides the exception raised by the work.
 */
final readonly class DoctrineTransactionalSession implements TransactionalSession
{
    public function __construct(private ManagerRegistry $registry, private LoggerInterface $logger)
    {
    }

    public function transactional(callable $work, ?string $lock = null): mixed
    {
        $connection = $this->registry->getConnection();
        \assert($connection instanceof Connection);

        $connection->beginTransaction();
        try {
            if (null !== $lock) {
                $connection->executeQuery('SELECT pg_advisory_xact_lock(hashtextextended(:name, 0))', ['name' => $lock]);
            }

            $result = $work();
            $connection->commit();

            return $result;
        } catch (\Throwable $error) {
            SafeRollback::rollBack($connection, $this->logger);

            throw $error;
        }
    }
}
