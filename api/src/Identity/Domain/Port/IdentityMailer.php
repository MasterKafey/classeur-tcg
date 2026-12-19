<?php

declare(strict_types=1);

namespace App\Identity\Domain\Port;

use App\Identity\Domain\User;

interface IdentityMailer
{
    public function sendEmailConfirmation(User $user, string $token): void;

    public function sendAlreadyRegistered(User $user): void;

    public function sendPasswordReset(User $user, string $token): void;
}
