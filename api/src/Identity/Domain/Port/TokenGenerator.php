<?php

declare(strict_types=1);

namespace App\Identity\Domain\Port;

interface TokenGenerator
{
    /**
     * A new random token: 32 random bytes encoded in base64url (43 characters).
     */
    public function generate(): string;
}
