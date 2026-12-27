<?php

declare(strict_types=1);

namespace App\Tests\Identity;

use App\Identity\Domain\CardLanguage;
use App\Identity\Domain\DisplayName;
use App\Identity\Domain\Email;
use App\Identity\Domain\Handle;
use App\Identity\Domain\HashedPassword;
use App\Identity\Domain\User;
use App\Identity\Domain\UserId;

final class UserFactory
{
    public const PASSWORD = 'motdepasse-long';

    public static function active(string $email = 'jean@exemple.fr', bool $admin = false, ?string $handle = null): User
    {
        $user = User::register(
            UserId::generate(),
            Email::fromString($email),
            DisplayName::fromString('Jean'),
            null === $handle ? self::uniqueHandle() : Handle::fromString($handle),
            HashedPassword::fromString('hashed:'.self::PASSWORD),
            CardLanguage::French,
            new \DateTimeImmutable('2026-01-01 10:00:00+00:00'),
        );
        $user->confirmEmail(new \DateTimeImmutable('2026-01-01 10:05:00+00:00'));
        if ($admin) {
            $user->grantAdmin();
        }
        $user->pullEvents();

        return $user;
    }

    /**
     * A handle no other test user has, for tests where the handle does not matter.
     */
    public static function uniqueHandle(): Handle
    {
        return Handle::fromString('user-'.bin2hex(random_bytes(6)));
    }
}
