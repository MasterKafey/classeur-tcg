<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Security;

use App\Identity\Domain\UserStatus;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * The account status is checked after the password: it is never disclosed to someone who does not know it.
 * Also runs when a session is refreshed, so blocking an account ends its sessions.
 */
final class UserChecker implements UserCheckerInterface
{
    public function checkPreAuth(UserInterface $user): void
    {
    }

    public function checkPostAuth(UserInterface $user, ?TokenInterface $token = null): void
    {
        if (!$user instanceof SecurityUser) {
            return;
        }

        match ($user->status()) {
            UserStatus::Pending->value => throw new AccountNotConfirmedException('Email address not confirmed.'),
            UserStatus::Blocked->value => throw new AccountBlockedException('Account blocked.'),
            default => null,
        };
    }
}
