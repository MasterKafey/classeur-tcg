<?php

declare(strict_types=1);

namespace App\Identity\Domain\Port;

use App\Identity\Domain\HashedPassword;
use App\Identity\Domain\PlainPassword;

interface PasswordHasher
{
    public function hash(PlainPassword $plain): HashedPassword;

    public function verify(HashedPassword $hashed, #[\SensitiveParameter] string $plain): bool;
}
