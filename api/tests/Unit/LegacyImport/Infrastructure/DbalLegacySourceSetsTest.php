<?php

declare(strict_types=1);

namespace App\Tests\Unit\LegacyImport\Infrastructure;

use App\LegacyImport\Infrastructure\Dbal\DbalLegacySource;
use App\LegacyImport\Infrastructure\Dbal\LegacyConnectionFactory;
use App\Tests\Shared\SpyLogger;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;

final class DbalLegacySourceSetsTest extends TestCase
{
    public function test_a_set_that_is_not_in_french_is_logged_because_the_import_brings_every_holding_in_french(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAllAssociative')->willReturn([
            ['code' => 'MAMO', 'nom' => 'Mamo', 'langue' => 'fr'],
            ['code' => 'LOB', 'nom' => 'Lob', 'langue' => 'en'],
        ]);
        $logger = new SpyLogger();

        $sets = (new DbalLegacySource(LegacyConnectionFactory::fromConnection($connection), $logger))->sets();

        self::assertSame(['MAMO', 'LOB'], array_map(static fn ($set): string => $set->code, $sets));
        self::assertCount(1, $logger->records);
        self::assertSame(LogLevel::WARNING, $logger->records[0]['level']);
        self::assertSame(['code' => 'LOB', 'language' => 'en'], $logger->records[0]['context']);
    }

    public function test_french_sets_are_not_logged(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAllAssociative')->willReturn([['code' => 'MAMO', 'nom' => 'Mamo', 'langue' => 'fr']]);
        $logger = new SpyLogger();

        (new DbalLegacySource(LegacyConnectionFactory::fromConnection($connection), $logger))->sets();

        self::assertSame([], $logger->records);
    }
}
