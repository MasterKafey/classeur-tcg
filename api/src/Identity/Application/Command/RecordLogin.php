<?php

declare(strict_types=1);

namespace App\Identity\Application\Command;

final readonly class RecordLogin
{
    public function __construct(public string $userId)
    {
    }
}
