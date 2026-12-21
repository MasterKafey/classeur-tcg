<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Persistence;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;

/**
 * Rolls a transaction back without letting a rollback failure (typically a lost connection) replace the exception
 * that caused the rollback: the rollback error is logged, the caller rethrows its own exception.
 */
final class SafeRollback
{
    public static function rollBack(Connection $connection, LoggerInterface $logger): void
    {
        try {
            $connection->rollBack();
        } catch (\Throwable $rollbackError) {
            $logger->error('The transaction could not be rolled back.', ['exception' => $rollbackError]);
        }
    }
}
