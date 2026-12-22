<?php

declare(strict_types=1);

namespace App\Tests\Unit\Collection\Application;

use App\Collection\Application\EventHandler\OnUserDeletedRemoveFollowedSets;
use App\Collection\Domain\FollowedSet;
use App\Identity\Domain\Event\UserDeleted;
use App\Identity\Domain\UserId;
use App\Tests\Collection\InMemory\InMemoryFollowedSetRepository;
use PHPUnit\Framework\TestCase;

final class OnUserDeletedRemoveFollowedSetsTest extends TestCase
{
    public function test_user_deleted_removes_followed_sets_idempotently(): void
    {
        $deleted = UserId::generate();
        $other = UserId::generate();
        $followed = new InMemoryFollowedSetRepository();
        $followed->add(new FollowedSet($deleted->toString(), '0190b000-0000-7000-8000-000000000001', new \DateTimeImmutable()));
        $followed->add(new FollowedSet($other->toString(), '0190b000-0000-7000-8000-000000000001', new \DateTimeImmutable()));
        $handler = new OnUserDeletedRemoveFollowedSets($followed);
        $event = new UserDeleted($deleted, new \DateTimeImmutable());

        $handler($event);
        $handler($event);

        self::assertSame(0, $followed->countForUser($deleted->toString()));
        self::assertSame(1, $followed->countForUser($other->toString()));
    }
}
