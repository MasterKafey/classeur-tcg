<?php

declare(strict_types=1);

namespace App\Tests\Unit\Collection\Domain;

use App\Collection\Domain\FollowedSet;
use PHPUnit\Framework\TestCase;

final class FollowedSetTest extends TestCase
{
    public function test_the_set_id_is_kept_in_lower_case_so_that_uppercase_spellings_name_the_same_set(): void
    {
        $at = new \DateTimeImmutable('2026-01-01 00:00:00+00:00');

        $followed = new FollowedSet('0190a000-0000-7000-8000-000000000001', '0190B000-0000-7000-8000-00000000ABCD', $at);

        self::assertSame('0190b000-0000-7000-8000-00000000abcd', $followed->setId());
        self::assertSame('0190a000-0000-7000-8000-000000000001', $followed->userId());
        self::assertSame($at, $followed->followedAt());
    }
}
