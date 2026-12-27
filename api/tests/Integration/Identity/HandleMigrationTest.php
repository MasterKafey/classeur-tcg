<?php

declare(strict_types=1);

namespace App\Tests\Integration\Identity;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use DoctrineMigrations\Version20261227100000;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Replays the migration on accounts created before it: the table is put back in its previous shape inside the
 * test transaction (PostgreSQL DDL is transactional, so everything is rolled back afterwards).
 */
final class HandleMigrationTest extends KernelTestCase
{
    private Connection $connection;

    protected function setUp(): void
    {
        $connection = self::getContainer()->get('doctrine')->getConnection();
        self::assertInstanceOf(Connection::class, $connection);
        $this->connection = $connection;

        $this->connection->executeStatement('DROP INDEX uniq_identity_user_handle');
        $this->connection->executeStatement('ALTER TABLE identity_user DROP handle, DROP profile_public');
    }

    private function insertAccount(string $id, string $displayName, string $createdAt): void
    {
        $this->connection->insert('identity_user', [
            'id' => $id,
            'email' => $id.'@exemple.fr',
            'display_name' => $displayName,
            'password_hash' => 'hash',
            'card_language' => 'fr',
            'status' => 'active',
            'admin' => 'false',
            'created_at' => $createdAt,
        ]);
    }

    private function migrate(): void
    {
        // Migrations are not autoloaded: the bundle loads them from their directory.
        require_once \dirname(__DIR__, 3).'/migrations/Version20261227100000.php';
        $migration = new Version20261227100000($this->connection, new NullLogger());
        $migration->up(new Schema());
        foreach ($migration->getSql() as $query) {
            /** @var array<string, mixed> $parameters */
            $parameters = $query->getParameters();
            /** @var array<string, string> $types */
            $types = $query->getTypes();
            $this->connection->executeStatement($query->getStatement(), $parameters, $types);
        }
    }

    public function test_existing_accounts_get_a_unique_handle_and_a_private_profile(): void
    {
        $this->insertAccount('0194f2d0-0000-7000-8000-000000000002', 'Etoily', '2026-02-01 10:00:00+00');
        $this->insertAccount('0194f2d0-0000-7000-8000-000000000001', 'Etoily', '2026-01-01 10:00:00+00');
        $this->insertAccount('0194f2d0-0000-7000-8000-000000000003', '★★★', '2026-03-01 10:00:00+00');
        $this->insertAccount('0194f2d0-0000-7000-8000-000000000004', 'Ça brûle !', '2026-04-01 10:00:00+00');
        $this->insertAccount('0194f2d0-0000-7000-8000-000000000005', 'Admin', '2026-05-01 10:00:00+00');

        $this->migrate();

        self::assertSame([
            ['handle' => 'etoily', 'profile_public' => false],
            ['handle' => 'etoily-2', 'profile_public' => false],
            ['handle' => 'collectionneur', 'profile_public' => false],
            ['handle' => 'ca-brule', 'profile_public' => false],
            ['handle' => 'collectionneur-2', 'profile_public' => false],
        ], $this->connection->fetchAllAssociative('SELECT handle, profile_public FROM identity_user ORDER BY id'));
        self::assertSame(1, $this->connection->fetchOne(
            "SELECT COUNT(*) FROM pg_indexes WHERE tablename = 'identity_user' AND indexname = 'uniq_identity_user_handle' AND indexdef LIKE 'CREATE UNIQUE INDEX%'",
        ));
        self::assertSame('NO', $this->connection->fetchOne(
            "SELECT is_nullable FROM information_schema.columns WHERE table_name = 'identity_user' AND column_name = 'handle'",
        ));
    }

    public function test_it_runs_on_an_empty_table(): void
    {
        $this->migrate();

        self::assertSame(0, $this->connection->fetchOne('SELECT COUNT(*) FROM identity_user'));
        self::assertSame(1, $this->connection->fetchOne("SELECT COUNT(*) FROM pg_indexes WHERE indexname = 'uniq_identity_user_handle'"));
    }
}
