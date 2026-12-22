<?php

declare(strict_types=1);

namespace App\Tests\Identity\InMemory;

use App\Identity\Domain\HashedPassword;
use App\Identity\Domain\PlainPassword;
use App\Identity\Domain\Port\PasswordHasher;

final class FakePasswordHasher implements PasswordHasher
{
    public int $hashCalls = 0;

    public function hash(PlainPassword $plain): HashedPassword
    {
        ++$this->hashCalls;

        return HashedPassword::fromString('hashed:'.$plain->toString());
    }

    public function verify(HashedPassword $hashed, #[\SensitiveParameter] string $plain): bool
    {
        return 'hashed:'.$plain === $hashed->toString();
    }
}
