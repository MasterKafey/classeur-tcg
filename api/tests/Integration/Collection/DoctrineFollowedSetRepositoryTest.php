<?php

declare(strict_types=1);

namespace App\Tests\Integration\Collection;

use App\Collection\Domain\Port\FollowedSetRepository;
use App\Tests\Contract\Collection\FollowedSetRepositoryContract;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineFollowedSetRepositoryTest extends KernelTestCase
{
    use FollowedSetRepositoryContract;

    protected function followedSets(): FollowedSetRepository
    {
        return self::getContainer()->get(FollowedSetRepository::class);
    }
}
