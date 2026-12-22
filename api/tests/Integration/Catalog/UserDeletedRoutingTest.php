<?php

declare(strict_types=1);

namespace App\Tests\Integration\Catalog;

use App\Catalog\Application\EventHandler\OnUserDeletedWithdrawDemands;
use App\Catalog\Domain\Port\SetDemandRepository;
use App\Catalog\Domain\SetId;
use App\Identity\Domain\Event\UserDeleted;
use App\Identity\Domain\UserId;
use App\Shared\Application\EventPublisher;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

final class UserDeletedRoutingTest extends KernelTestCase
{
    public function test_user_deleted_is_routed_to_async_transport(): void
    {
        $transport = self::getContainer()->get('messenger.transport.async');
        self::assertInstanceOf(InMemoryTransport::class, $transport);
        $transport->reset();

        self::getContainer()->get(EventPublisher::class)->publish(new UserDeleted(UserId::generate(), new \DateTimeImmutable()));

        $queued = $transport->getSent();
        self::assertCount(1, $queued);
        self::assertInstanceOf(UserDeleted::class, $queued[0]->getMessage());
        $transport->reset();
    }

    public function test_on_user_deleted_removes_all_demands_and_is_idempotent(): void
    {
        $demands = self::getContainer()->get(SetDemandRepository::class);
        $userId = UserId::generate();
        $other = UserId::generate();
        $set = SetId::generate();
        $demands->add($userId->toString(), $set);
        $demands->add($other->toString(), $set);

        $handler = new OnUserDeletedWithdrawDemands($demands);
        $event = new UserDeleted($userId, new \DateTimeImmutable());
        $handler($event);
        $handler($event);

        self::assertTrue($demands->hasDemand($set), 'the other user still follows it');
        $demands->removeAllForUser($other->toString());
        self::assertFalse($demands->hasDemand($set));
    }
}
