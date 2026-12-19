<?php

declare(strict_types=1);

namespace App\Tests\Integration\Shared;

use App\Shared\Application\TransactionalSession;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineTransactionalSessionTest extends KernelTestCase
{
    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine')->getConnection();
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }

    private function advisoryLocksHeld(): int
    {
        $count = $this->connection()->fetchOne("SELECT COUNT(*) FROM pg_locks WHERE locktype = 'advisory' AND pid = pg_backend_pid()");
        self::assertIsNumeric($count);

        return (int) $count;
    }

    public function test_the_work_runs_in_a_transaction_holding_the_named_advisory_lock_and_its_result_is_returned(): void
    {
        $session = self::getContainer()->get(TransactionalSession::class);
        $connection = $this->connection();
        $levelBefore = $connection->getTransactionNestingLevel();
        $locksBefore = $this->advisoryLocksHeld();

        $result = $session->transactional(function () use ($connection, $levelBefore, $locksBefore): int {
            self::assertSame($levelBefore + 1, $connection->getTransactionNestingLevel());
            self::assertSame($locksBefore + 1, $this->advisoryLocksHeld());

            return $levelBefore + 100;
        }, 'test.lock');

        self::assertSame($levelBefore + 100, $result);
        self::assertSame($levelBefore, $connection->getTransactionNestingLevel());
    }

    public function test_no_lock_is_taken_when_none_is_named(): void
    {
        $session = self::getContainer()->get(TransactionalSession::class);
        $locksBefore = $this->advisoryLocksHeld();

        $session->transactional(function () use ($locksBefore): void {
            self::assertSame($locksBefore, $this->advisoryLocksHeld());
        });
    }

    public function test_two_names_take_two_distinct_locks_and_the_same_name_is_reentrant(): void
    {
        $session = self::getContainer()->get(TransactionalSession::class);
        $before = $this->advisoryLocksHeld();

        $session->transactional(function () use ($session, $before): void {
            $session->transactional(function () use ($before): void {
                self::assertSame($before + 2, $this->advisoryLocksHeld());
            }, 'test.other');
        }, 'test.lock');
    }

    public function test_an_exception_rolls_the_work_back_and_is_rethrown(): void
    {
        $session = self::getContainer()->get(TransactionalSession::class);
        $connection = $this->connection();
        $levelBefore = $connection->getTransactionNestingLevel();
        $connection->executeStatement('CREATE TEMPORARY TABLE tx_probe (value INT)');

        try {
            $session->transactional(static function () use ($connection): void {
                $connection->executeStatement('INSERT INTO tx_probe VALUES (1)');
                throw new \RuntimeException('boom');
            }, 'test.lock');
        } catch (\RuntimeException $exception) {
            self::assertSame('boom', $exception->getMessage());
        }

        $rows = $connection->fetchOne('SELECT COUNT(*) FROM tx_probe');
        self::assertSame(0, $rows);
        self::assertSame($levelBefore, $connection->getTransactionNestingLevel());
    }
}
