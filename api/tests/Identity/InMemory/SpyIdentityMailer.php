<?php

declare(strict_types=1);

namespace App\Tests\Identity\InMemory;

use App\Identity\Domain\Port\IdentityMailer;
use App\Identity\Domain\User;

final class SpyIdentityMailer implements IdentityMailer
{
    /** @var list<array{user: User, token: string}> */
    public array $confirmations = [];

    /** @var list<User> */
    public array $alreadyRegistered = [];

    /** @var list<array{user: User, token: string}> */
    public array $passwordResets = [];

    public function sendEmailConfirmation(User $user, string $token): void
    {
        $this->confirmations[] = ['user' => $user, 'token' => $token];
    }

    public function sendAlreadyRegistered(User $user): void
    {
        $this->alreadyRegistered[] = $user;
    }

    public function sendPasswordReset(User $user, string $token): void
    {
        $this->passwordResets[] = ['user' => $user, 'token' => $token];
    }
}
