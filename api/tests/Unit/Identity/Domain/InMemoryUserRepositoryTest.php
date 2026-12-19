<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Domain;

use App\Identity\Domain\Port\UserRepository;
use App\Tests\Contract\Identity\UserRepositoryContract;
use App\Tests\Identity\InMemory\InMemoryUserRepository;
use PHPUnit\Framework\TestCase;

final class InMemoryUserRepositoryTest extends TestCase
{
    use UserRepositoryContract;

    private InMemoryUserRepository $repository;

    protected function setUp(): void
    {
        $this->repository = new InMemoryUserRepository();
    }

    protected function userRepository(): UserRepository
    {
        return $this->repository;
    }

    public function test_saving_the_same_user_again_is_fine(): void
    {
        $user = $this->newUser();
        $this->repository->save($user);
        $this->repository->save($user);

        self::assertSame(1, $this->repository->search('', 1, 10)['total']);
    }
}
