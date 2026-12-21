<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure;

use App\Shared\Infrastructure\Persistence\DoctrineTransactionalSession;
use App\Tests\Shared\SpyLogger;
use Doctrine\DBAL\Connection;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;

final class DoctrineTransactionalSessionTest extends TestCase
{
    public function test_a_failing_rollback_is_logged_and_the_original_exception_rethrown(): void
    {
        $rollbackError = new \RuntimeException('connection lost');
        $connection = $this->createStub(Connection::class);
        $connection->method('rollBack')->willThrowException($rollbackError);
        $registry = $this->createStub(ManagerRegistry::class);
        $registry->method('getConnection')->willReturn($connection);
        $logger = new SpyLogger();
        $original = new \DomainException('the work failed');

        $thrown = null;
        try {
            (new DoctrineTransactionalSession($registry, $logger))->transactional(static function () use ($original): never {
                throw $original;
            });
        } catch (\DomainException $error) {
            $thrown = $error;
        }

        self::assertSame($original, $thrown);

        self::assertCount(1, $logger->records);
        self::assertSame(LogLevel::ERROR, $logger->records[0]['level']);
        self::assertSame($rollbackError, $logger->records[0]['context']['exception'] ?? null);
    }
}
