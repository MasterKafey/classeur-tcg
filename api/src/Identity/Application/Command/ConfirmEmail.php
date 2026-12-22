<?php

declare(strict_types=1);

namespace App\Identity\Application\Command;

final readonly class ConfirmEmail
{
    public function __construct(
        #[\SensitiveParameter]
        public string $token,
    ) {
    }
}
