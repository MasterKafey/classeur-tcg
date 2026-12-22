<?php

declare(strict_types=1);

namespace App\Tests\Identity\InMemory;

use App\Identity\Domain\HashedPassword;
use App\Identity\Domain\PlainPassword;
use App\Identity\Domain\Port\PasswordHasher;

final class FakePasswordHasher implements PasswordHasher
{
    public int $hashCalls = 0;

    /** Called on each verification (a test can observe when it happens). */
    public ?\Closure $onVerify = null;

    public function hash(PlainPassword $plain): HashedPassword
    {
        ++$this->hashCalls;

        return HashedPassword::fromString('hashed:'.$plain->toString());
    }

    public function verify(HashedPassword $hashed, #[\SensitiveParameter] string $plain): bool
    {
        if (null !== $this->onVerify) {
            ($this->onVerify)();
        }

        return 'hashed:'.$plain === $hashed->toString();
    }
}
