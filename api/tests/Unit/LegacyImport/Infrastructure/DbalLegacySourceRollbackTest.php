<?php

declare(strict_types=1);

namespace App\Tests\Unit\LegacyImport\Infrastructure;

use App\LegacyImport\Infrastructure\Dbal\DbalLegacySource;
use App\LegacyImport\Infrastructure\Dbal\LegacyConnectionFactory;
use App\Tests\Shared\SpyLogger;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;

final class DbalLegacySourceRollbackTest extends TestCase
{
    private SpyLogger $logger;
    private DbalLegacySource $source;
    private \RuntimeException $rollbackError;

    protected function setUp(): void
    {
        $this->rollbackError = new \RuntimeException('connection lost');
        $connection = $this->createStub(Connection::class);
        $connection->method('rollBack')->willThrowException($this->rollbackError);
        $this->logger = new SpyLogger();
        $this->source = new DbalLegacySource(LegacyConnectionFactory::fromConnection($connection), $this->logger);
    }

    public function test_a_failing_rollback_is_logged_and_the_original_exception_rethrown(): void
    {
        $original = new \UnexpectedValueException('unexpected row');

        $thrown = null;
        try {
            $this->source->readOnly(static function () use ($original): never {
                throw $original;
            });
        } catch (\UnexpectedValueException $error) {
            $thrown = $error;
        }

        self::assertSame($original, $thrown);

        self::assertCount(1, $this->logger->records);
        self::assertSame(LogLevel::ERROR, $this->logger->records[0]['level']);
        self::assertSame($this->rollbackError, $this->logger->records[0]['context']['exception'] ?? null);
    }

    public function test_a_failing_rollback_after_a_successful_read_is_logged_and_the_result_kept(): void
    {
        self::assertSame(['row'], $this->source->readOnly(self::rows(...)));
        self::assertCount(1, $this->logger->records);
    }

    /**
     * @return list<string>
     */
    private static function rows(): array
    {
        return ['row'];
    }
}
