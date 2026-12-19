<?php

declare(strict_types=1);

namespace App\Tests\Unit\Collection\Persistence;

use App\Collection\Domain\Port\FollowedSetRepository;
use App\Tests\Collection\InMemory\InMemoryFollowedSetRepository;
use App\Tests\Contract\Collection\FollowedSetRepositoryContract;
use PHPUnit\Framework\TestCase;

final class InMemoryFollowedSetRepositoryTest extends TestCase
{
    use FollowedSetRepositoryContract;

    protected function followedSets(): FollowedSetRepository
    {
        return new InMemoryFollowedSetRepository();
    }
}
