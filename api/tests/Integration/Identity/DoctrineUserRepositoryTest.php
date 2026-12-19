<?php

declare(strict_types=1);

namespace App\Tests\Integration\Identity;

use App\Identity\Domain\Port\UserRepository;
use App\Tests\Contract\Identity\UserRepositoryContract;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineUserRepositoryTest extends KernelTestCase
{
    use UserRepositoryContract;

    protected function userRepository(): UserRepository
    {
        return self::getContainer()->get(UserRepository::class);
    }

    protected function forgetLoadedUsers(): void
    {
        $registry = self::getContainer()->get('doctrine');
        $registry->getManager()->clear();
    }
}
