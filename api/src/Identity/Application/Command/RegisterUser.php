<?php

declare(strict_types=1);

namespace App\Identity\Application\Command;

final readonly class RegisterUser
{
    public function __construct(
        public string $email,
        public string $displayName,
        #[\SensitiveParameter]
        public string $password,
        public string $cardLanguage = 'fr',
    ) {
    }
}
