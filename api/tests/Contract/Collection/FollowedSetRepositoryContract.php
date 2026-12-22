<?php

declare(strict_types=1);

namespace App\Tests\Contract\Collection;

use App\Collection\Domain\FollowedSet;
use App\Collection\Domain\Port\FollowedSetRepository;

/**
 * Behaviour every FollowedSetRepository implementation must honour (in-memory and Doctrine alike).
 */
trait FollowedSetRepositoryContract
{
    private const USER_A = '0199aaaa-bbbb-7ccc-8ddd-eeeeffff0001';
    private const USER_B = '0199aaaa-bbbb-7ccc-8ddd-eeeeffff0002';
    private const SET_1 = '0199aaaa-bbbb-7ccc-8ddd-000000000001';
    private const SET_2 = '0199aaaa-bbbb-7ccc-8ddd-000000000002';

    abstract protected function followedSets(): FollowedSetRepository;

    public function test_add_is_idempotent_and_keeps_the_first_date(): void
    {
        $repository = $this->followedSets();
        $first = new \DateTimeImmutable('2026-03-04 05:06:07+00:00');

        $repository->add(new FollowedSet(self::USER_A, self::SET_1, $first));
        $repository->add(new FollowedSet(self::USER_A, self::SET_1, new \DateTimeImmutable('2026-09-09 00:00:00+00:00')));

        self::assertTrue($repository->isFollowed(self::USER_A, self::SET_1));
        self::assertFalse($repository->isFollowed(self::USER_B, self::SET_1));
        self::assertFalse($repository->isFollowed(self::USER_A, self::SET_2));
        self::assertSame(1, $repository->countForUser(self::USER_A));
        $listed = $repository->listForUser(self::USER_A);
        self::assertCount(1, $listed);
        self::assertSame(self::USER_A, $listed[0]->userId());
        self::assertSame(self::SET_1, $listed[0]->setId());
        self::assertSame($first->getTimestamp(), $listed[0]->followedAt()->getTimestamp());
    }

    public function test_count_and_list_are_per_user(): void
    {
        $repository = $this->followedSets();
        $at = new \DateTimeImmutable('2026-01-01 00:00:00+00:00');
        $repository->add(new FollowedSet(self::USER_A, self::SET_1, $at));
        $repository->add(new FollowedSet(self::USER_A, self::SET_2, $at));
        $repository->add(new FollowedSet(self::USER_B, self::SET_1, $at));

        self::assertSame(2, $repository->countForUser(self::USER_A));
        self::assertSame(1, $repository->countForUser(self::USER_B));
        self::assertSame(0, $repository->countForUser('0199aaaa-bbbb-7ccc-8ddd-eeeeffff0009'));
        $sets = array_map(static fn (FollowedSet $followed): string => $followed->setId(), $repository->listForUser(self::USER_A));
        sort($sets);
        self::assertSame([self::SET_1, self::SET_2], $sets);
    }

    public function test_remove_is_idempotent_and_scoped(): void
    {
        $repository = $this->followedSets();
        $at = new \DateTimeImmutable('2026-01-01 00:00:00+00:00');
        $repository->add(new FollowedSet(self::USER_A, self::SET_1, $at));
        $repository->add(new FollowedSet(self::USER_B, self::SET_1, $at));

        $repository->remove(self::USER_A, self::SET_1);
        $repository->remove(self::USER_A, self::SET_1);

        self::assertFalse($repository->isFollowed(self::USER_A, self::SET_1));
        self::assertTrue($repository->isFollowed(self::USER_B, self::SET_1));
    }

    public function test_remove_all_for_user_is_idempotent_and_scoped(): void
    {
        $repository = $this->followedSets();
        $at = new \DateTimeImmutable('2026-01-01 00:00:00+00:00');
        $repository->add(new FollowedSet(self::USER_A, self::SET_1, $at));
        $repository->add(new FollowedSet(self::USER_A, self::SET_2, $at));
        $repository->add(new FollowedSet(self::USER_B, self::SET_1, $at));

        $repository->removeAllForUser(self::USER_A);
        $repository->removeAllForUser(self::USER_A);

        self::assertSame(0, $repository->countForUser(self::USER_A));
        self::assertSame(1, $repository->countForUser(self::USER_B));
    }
}
