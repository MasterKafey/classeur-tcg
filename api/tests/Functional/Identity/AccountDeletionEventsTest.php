<?php

declare(strict_types=1);

namespace App\Tests\Functional\Identity;

use App\Catalog\Domain\Port\SetDemandRepository;
use App\Catalog\Domain\SetId;
use App\Collection\Domain\FollowedSet;
use App\Collection\Domain\Port\FollowedSetRepository;
use App\Identity\Domain\Event\UserDeleted;
use App\Tests\Functional\ApiTestCase;
use App\Tests\Identity\FlakyUserDeletedSubscriber;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

/**
 * UserDeleted reaches the other contexts through the asynchronous transport, consumed by the real worker command:
 * the deletion request does not depend on its subscribers, and a failing subscriber is retried until it succeeds.
 */
final class AccountDeletionEventsTest extends ApiTestCase
{
    use ClockSensitiveTrait;

    protected function setUp(): void
    {
        parent::setUp();
        FlakyUserDeletedSubscriber::reset();
    }

    protected function tearDown(): void
    {
        FlakyUserDeletedSubscriber::reset();
        parent::tearDown();
    }

    public function test_a_subscriber_failing_once_is_retried_and_the_data_of_the_account_is_removed(): void
    {
        $clock = self::mockTime();
        $this->registerAndConfirm('jean@exemple.fr');
        $this->login('jean@exemple.fr');
        $userId = $this->currentUserId();
        $set = SetId::generate();
        static::getContainer()->get(SetDemandRepository::class)->add($userId, $set);
        static::getContainer()->get(FollowedSetRepository::class)->add(new FollowedSet($userId, $set->toString(), new \DateTimeImmutable()));
        FlakyUserDeletedSubscriber::$failuresLeft = 1;

        // The deletion is committed and answered before any subscriber runs.
        $this->postJson('/api/me/delete', ['currentPassword' => self::PASSWORD]);
        self::assertResponseStatusCodeSame(204);
        self::assertSame(0, FlakyUserDeletedSubscriber::$calls);
        $transport = $this->asyncTransport();
        self::assertSame([UserDeleted::class], $this->queuedMessages($transport));

        // First delivery: the flaky subscriber fails, the event goes back to the transport, one minute later.
        $this->consumeOneMessage();
        self::assertSame(1, FlakyUserDeletedSubscriber::$calls);
        self::assertSame([], [...$transport->get()], 'not available before its delay');
        $queued = $transport->all();
        self::assertCount(1, $queued);
        self::assertSame(1, $queued[0]->last(RedeliveryStamp::class)?->getRetryCount());
        $delay = $queued[0]->last(DelayStamp::class)?->getDelay();
        self::assertNotNull($delay);
        // 60 s, give or take the 10 % jitter of the retry strategy.
        self::assertGreaterThanOrEqual(54_000, $delay);
        self::assertLessThanOrEqual(66_000, $delay);

        // Second delivery, once the delay has passed: the subscriber succeeds, nothing is left.
        $clock->sleep(70);
        $this->consumeOneMessage();
        self::assertSame(2, FlakyUserDeletedSubscriber::$calls);
        self::assertSame([], $this->queuedMessages($transport));
        $failed = static::getContainer()->get('messenger.transport.failed');
        self::assertInstanceOf(InMemoryTransport::class, $failed);
        self::assertSame([], $failed->getSent());

        self::assertFalse(static::getContainer()->get(SetDemandRepository::class)->hasDemand($set));
        self::assertSame(0, static::getContainer()->get(FollowedSetRepository::class)->countForUser($userId));
    }

    private function asyncTransport(): InMemoryTransport
    {
        $transport = static::getContainer()->get('messenger.transport.async');
        self::assertInstanceOf(InMemoryTransport::class, $transport);

        return $transport;
    }

    /**
     * What the worker of production runs (bin/console messenger:consume async), in the kernel of the last request
     * so that it reads the same in-memory transport. Services are not reset (--no-reset): that would empty it.
     */
    private function consumeOneMessage(): void
    {
        // Taken from the container rather than through a console Application: booting it again would reset the
        // services, the in-memory transport included.
        $command = static::getContainer()->get('console.command.messenger_consume_messages');
        $tester = new CommandTester($command);
        $tester->execute(['receivers' => ['async'], '--limit' => '1', '--time-limit' => '10', '--no-reset' => null]);
        $tester->assertCommandIsSuccessful();
    }

    /**
     * @return list<class-string>
     */
    private function queuedMessages(InMemoryTransport $transport): array
    {
        return array_values(array_map(static fn (Envelope $envelope): string => $envelope->getMessage()::class, $transport->all()));
    }
}
