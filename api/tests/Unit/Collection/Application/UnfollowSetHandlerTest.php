<?php

declare(strict_types=1);

namespace App\Tests\Unit\Collection\Application;

use App\Catalog\Application\Command\WithdrawSetDemand;
use App\Collection\Application\Command\UnfollowSet;
use App\Collection\Application\Command\UnfollowSetHandler;
use App\Collection\Domain\FollowedSet;
use App\Tests\Collection\InMemory\InMemoryFollowedSetRepository;
use App\Tests\Collection\RecordingCommandBus;
use App\Tests\Shared\ImmediateTransactionalSession;
use PHPUnit\Framework\TestCase;

final class UnfollowSetHandlerTest extends TestCase
{
    private const ALICE = '0190a000-0000-7000-8000-000000000001';
    private const BOB = '0190a000-0000-7000-8000-000000000002';
    private const SET = '0190b000-0000-7000-8000-000000000001';

    public function test_unfollow_withdraws_demand_and_is_idempotent(): void
    {
        $followed = new InMemoryFollowedSetRepository();
        $followed->add(new FollowedSet(self::ALICE, self::SET, new \DateTimeImmutable()));
        $followed->add(new FollowedSet(self::BOB, self::SET, new \DateTimeImmutable()));
        $commands = new RecordingCommandBus();
        $transaction = new ImmediateTransactionalSession();
        $handler = new UnfollowSetHandler($followed, $commands, $transaction);

        $handler(new UnfollowSet(self::ALICE, strtoupper(self::SET)));
        $handler(new UnfollowSet(self::ALICE, self::SET));

        self::assertFalse($followed->isFollowed(self::ALICE, self::SET));
        self::assertTrue($followed->isFollowed(self::BOB, self::SET));
        self::assertEquals(
            [new WithdrawSetDemand(self::ALICE, self::SET), new WithdrawSetDemand(self::ALICE, self::SET)],
            $commands->dispatched,
            'withdrawn again even when nothing was followed: the demand may be left over',
        );
        self::assertSame(
            ['collection.follow.'.self::ALICE, 'collection.follow.'.self::ALICE],
            $transaction->locks,
            'one transaction each, under the same per-user lock as follow',
        );
    }

    public function test_the_removal_is_rolled_back_with_the_transaction_when_the_withdrawal_fails(): void
    {
        $followed = new InMemoryFollowedSetRepository();
        $followed->add(new FollowedSet(self::ALICE, self::SET, new \DateTimeImmutable()));
        $commands = new RecordingCommandBus();
        $commands->failWith = new \RuntimeException('database down');
        $transaction = new ImmediateTransactionalSession();
        $handler = new UnfollowSetHandler($followed, $commands, $transaction);

        try {
            $handler(new UnfollowSet(self::ALICE, self::SET));
            self::fail('expected the failure to propagate');
        } catch (\RuntimeException $e) {
            self::assertSame('database down', $e->getMessage());
        }

        self::assertSame(['collection.follow.'.self::ALICE], $transaction->locks, 'both writes ran in the transaction');
    }
}
