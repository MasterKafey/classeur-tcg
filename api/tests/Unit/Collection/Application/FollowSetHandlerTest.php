<?php

declare(strict_types=1);

namespace App\Tests\Unit\Collection\Application;

use App\Catalog\Application\Command\RegisterSetDemand;
use App\Catalog\Domain\Exception\SetNotFound;
use App\Collection\Application\Command\FollowSet;
use App\Collection\Application\Command\FollowSetHandler;
use App\Collection\Domain\Exception\FollowLimitReached;
use App\Collection\Domain\FollowedSet;
use App\Tests\Collection\InMemory\InMemoryFollowedSetRepository;
use App\Tests\Collection\RecordingCommandBus;
use App\Tests\Shared\FrozenClock;
use App\Tests\Shared\ImmediateTransactionalSession;
use PHPUnit\Framework\TestCase;

final class FollowSetHandlerTest extends TestCase
{
    private const ALICE = '0190a000-0000-7000-8000-000000000001';
    private const SET = '0190b000-0000-7000-8000-000000000001';

    private InMemoryFollowedSetRepository $followed;
    private RecordingCommandBus $commands;
    private ImmediateTransactionalSession $transaction;
    private FollowSetHandler $handler;

    protected function setUp(): void
    {
        $this->followed = new InMemoryFollowedSetRepository();
        $this->commands = new RecordingCommandBus();
        $this->transaction = new ImmediateTransactionalSession();
        $this->handler = new FollowSetHandler($this->followed, $this->commands, $this->transaction, new FrozenClock('2026-05-06 07:08:09'));
    }

    public function test_follow_records_followed_set_and_registers_demand(): void
    {
        ($this->handler)(new FollowSet(self::ALICE, self::SET));

        self::assertTrue($this->followed->isFollowed(self::ALICE, self::SET));
        self::assertEquals([new RegisterSetDemand(self::ALICE, self::SET)], $this->commands->dispatched);
        $listed = $this->followed->listForUser(self::ALICE);
        self::assertSame('2026-05-06T07:08:09+00:00', $listed[0]->followedAt()->format(\DATE_ATOM));
        self::assertSame(['collection.follow.'.self::ALICE], $this->transaction->locks, 'serialized per user');
    }

    public function test_follow_twice_is_idempotent(): void
    {
        ($this->handler)(new FollowSet(self::ALICE, self::SET));
        ($this->handler)(new FollowSet(self::ALICE, strtoupper(self::SET)));

        self::assertSame(1, $this->followed->countForUser(self::ALICE));
        self::assertCount(1, $this->commands->dispatched, 'no second demand registration');
    }

    public function test_follow_unknown_set_fails_not_found_and_records_nothing(): void
    {
        $this->commands->failWith = new SetNotFound();

        try {
            ($this->handler)(new FollowSet(self::ALICE, self::SET));
            self::fail('expected SetNotFound');
        } catch (SetNotFound) {
        }

        self::assertFalse($this->followed->isFollowed(self::ALICE, self::SET));
        self::assertSame(0, $this->followed->countForUser(self::ALICE));
    }

    public function test_the_301st_follow_fails_with_follow_limit_reached(): void
    {
        $this->followMany(self::ALICE, 300);

        try {
            ($this->handler)(new FollowSet(self::ALICE, self::SET));
            self::fail('expected FollowLimitReached');
        } catch (FollowLimitReached) {
        }

        self::assertFalse($this->followed->isFollowed(self::ALICE, self::SET));
        self::assertSame([], $this->commands->dispatched);
    }

    public function test_the_300th_follow_is_accepted_and_an_already_followed_set_passes_at_the_limit(): void
    {
        $this->followMany(self::ALICE, 299);

        ($this->handler)(new FollowSet(self::ALICE, self::SET));
        self::assertSame(300, $this->followed->countForUser(self::ALICE));

        ($this->handler)(new FollowSet(self::ALICE, self::SET));
        self::assertSame(300, $this->followed->countForUser(self::ALICE));
    }

    public function test_the_limit_is_per_user(): void
    {
        $this->followMany(self::ALICE, 300);
        $bob = '0190a000-0000-7000-8000-000000000002';

        ($this->handler)(new FollowSet($bob, self::SET));

        self::assertSame(1, $this->followed->countForUser($bob));
    }

    private function followMany(string $userId, int $count): void
    {
        for ($i = 1; $i <= $count; ++$i) {
            $this->followed->add(new FollowedSet($userId, \sprintf('0190c000-0000-7000-8000-%012d', $i), new \DateTimeImmutable()));
        }
    }
}
