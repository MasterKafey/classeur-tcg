<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Domain;

use App\Identity\Domain\Port\VerificationTokenRepository;
use App\Tests\Contract\Identity\VerificationTokenRepositoryContract;
use App\Tests\Identity\InMemory\InMemoryVerificationTokenRepository;
use PHPUnit\Framework\TestCase;

final class InMemoryVerificationTokenRepositoryTest extends TestCase
{
    use VerificationTokenRepositoryContract;

    private InMemoryVerificationTokenRepository $repository;

    protected function setUp(): void
    {
        $this->repository = new InMemoryVerificationTokenRepository();
    }

    protected function tokenRepository(): VerificationTokenRepository
    {
        return $this->repository;
    }
}
