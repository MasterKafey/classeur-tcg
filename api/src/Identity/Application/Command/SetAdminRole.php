<?php

declare(strict_types=1);

namespace App\Identity\Application\Command;

final readonly class SetAdminRole
{
    public function __construct(
        public string $userId,
        public bool $admin,
    ) {
    }
}
