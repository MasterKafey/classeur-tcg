<?php

declare(strict_types=1);

namespace App\Identity\Application\Command;

final readonly class ResendConfirmation
{
    public function __construct(public string $email)
    {
    }
}
