<?php

declare(strict_types=1);

namespace App\LegacyImport\Infrastructure\Dbal;

use App\LegacyImport\Application\Port\LegacySourceNotConfigured;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;

/**
 * Connection to the old database, created on first use from LEGACY_DATABASE_URL (empty outside the one-shot import,
 * so no Doctrine connection is declared for it). The session is read only: every transaction refuses writes.
 */
final class LegacyConnectionFactory
{
    private ?Connection $connection = null;
    private bool $readOnly = false;

    public function __construct(private readonly string $url)
    {
    }

    /**
     * Wraps an already open connection (tests: the test database with another search_path).
     */
    public static function fromConnection(Connection $connection): self
    {
        $factory = new self('');
        $factory->connection = $connection;

        return $factory;
    }

    public function connection(): Connection
    {
        if (null === $this->connection) {
            if ('' === trim($this->url)) {
                throw new LegacySourceNotConfigured();
            }

            $parser = new DsnParser(['postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql', 'pgsql' => 'pdo_pgsql']);
            $this->connection = DriverManager::getConnection($parser->parse($this->url));
        }

        if (!$this->readOnly) {
            $this->connection->executeStatement('SET SESSION default_transaction_read_only = on');
            $this->readOnly = true;
        }

        return $this->connection;
    }
}
