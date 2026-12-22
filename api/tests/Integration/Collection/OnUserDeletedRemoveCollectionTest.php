<?php

declare(strict_types=1);

namespace App\Tests\Integration\Collection;

use App\Collection\Application\EventHandler\OnUserDeletedRemoveCollection;
use App\Collection\Domain\Batch;
use App\Collection\Domain\BatchKind;
use App\Collection\Domain\Holding;
use App\Collection\Domain\Language;
use App\Collection\Domain\Port\BatchRepository;
use App\Collection\Domain\Port\HoldingRepository;
use App\Identity\Domain\Event\UserDeleted;
use App\Identity\Domain\UserId;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The deletion of an account, against the database: no holding, batch nor movement of the user remains.
 */
final class OnUserDeletedRemoveCollectionTest extends KernelTestCase
{
    private const SET = '0199aaaa-bbbb-7ccc-8ddd-000000000001';
    private const CARD = '0199aaaa-bbbb-7ccc-8ddd-0000000000c1';
    private const PRINTING = '0199aaaa-bbbb-7ccc-8ddd-0000000000a1';

    public function test_user_deleted_removes_holdings_batches_movements_idempotently(): void
    {
        $container = self::getContainer();
        $holdings = $container->get(HoldingRepository::class);
        $batches = $container->get(BatchRepository::class);
        $handler = $container->get(OnUserDeletedRemoveCollection::class);
        $connection = $container->get('doctrine')->getConnection();
        self::assertInstanceOf(Connection::class, $connection);

        $deleted = UserId::generate();
        $other = UserId::generate();
        foreach ([$deleted, $other] as $user) {
            $holding = Holding::open($user->toString(), self::PRINTING, Language::French, self::CARD, self::SET, new \DateTimeImmutable());
            $holding->apply(3, new \DateTimeImmutable());
            $holdings->save($holding);
            $batch = Batch::open($user->toString(), BatchKind::QuickEntry, self::SET, null, new \DateTimeImmutable());
            $batch->record(self::PRINTING, Language::French, 3, 3);
            $batch->record(self::PRINTING, Language::English, 1, 1);
            $batches->add($batch);
        }
        $count = static function (string $table, UserId $user) use ($connection): int {
            $count = $connection->fetchOne('SELECT CAST(COUNT(*) AS integer) FROM '.$table.' WHERE user_id = :user', ['user' => $user->toString()]);
            self::assertIsInt($count);

            return $count;
        };
        self::assertSame(2, $count('collection_movement', $deleted));

        $event = new UserDeleted($deleted, new \DateTimeImmutable());
        $handler($event);
        $handler($event);

        foreach (['collection_holding', 'collection_batch', 'collection_movement'] as $table) {
            self::assertSame(0, $count($table, $deleted), $table);
        }
        self::assertSame(1, $count('collection_holding', $other));
        self::assertSame(1, $count('collection_batch', $other));
        self::assertSame(2, $count('collection_movement', $other));
    }
}
