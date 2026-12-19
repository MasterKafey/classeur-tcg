<?php

declare(strict_types=1);

namespace App\Tests\Integration\Identity;

use App\Identity\Domain\Port\VerificationTokenRepository;
use App\Tests\Contract\Identity\VerificationTokenRepositoryContract;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineVerificationTokenRepositoryTest extends KernelTestCase
{
    use VerificationTokenRepositoryContract;

    protected function tokenRepository(): VerificationTokenRepository
    {
        return self::getContainer()->get(VerificationTokenRepository::class);
    }

    protected function forgetLoadedTokens(): void
    {
        $registry = self::getContainer()->get('doctrine');
        $registry->getManager()->clear();
    }
}
