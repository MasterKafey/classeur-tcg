<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Security;

use App\Identity\Domain\HashedPassword;
use App\Identity\Domain\PlainPassword;
use App\Identity\Domain\Port\PasswordHasher;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\PasswordHasher\PasswordHasherInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;

/**
 * Hashes with the algorithm configured for security.password_hashers ("auto": the best available one).
 */
final readonly class SymfonyPasswordHasher implements PasswordHasher
{
    public function __construct(private PasswordHasherFactoryInterface $hasherFactory)
    {
    }

    public function hash(PlainPassword $plain): HashedPassword
    {
        return HashedPassword::fromString($this->hasher()->hash($plain->toString()));
    }

    public function verify(HashedPassword $hashed, #[\SensitiveParameter] string $plain): bool
    {
        return $this->hasher()->verify($hashed->toString(), $plain);
    }

    private function hasher(): PasswordHasherInterface
    {
        return $this->hasherFactory->getPasswordHasher(PasswordAuthenticatedUserInterface::class);
    }
}
