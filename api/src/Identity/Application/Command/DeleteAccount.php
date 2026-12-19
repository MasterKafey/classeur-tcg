<?php

declare(strict_types=1);

namespace App\Identity\Application\Command;

final readonly class DeleteAccount
{
    public function __construct(
        public string $userId,
        #[\SensitiveParameter]
        public string $currentPassword,
    ) {
    }
}
