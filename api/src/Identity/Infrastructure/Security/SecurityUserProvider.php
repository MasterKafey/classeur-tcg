<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Security;

use App\Identity\Domain\Email;
use App\Identity\Domain\Exception\InvalidEmail;
use App\Identity\Domain\Exception\UserNotFound;
use App\Identity\Domain\Port\UserRepository;
use App\Identity\Domain\UserId;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * @implements UserProviderInterface<SecurityUser>
 */
final readonly class SecurityUserProvider implements UserProviderInterface
{
    public function __construct(private UserRepository $users)
    {
    }

    public function loadUserByIdentifier(string $identifier): SecurityUser
    {
        try {
            $user = $this->users->findByEmail(Email::fromString($identifier));
        } catch (InvalidEmail) {
            // A malformed address behaves exactly like an unknown one.
            throw new UserNotFoundException();
        }

        if (null === $user) {
            throw new UserNotFoundException();
        }

        return SecurityUser::fromUser($user);
    }

    public function refreshUser(UserInterface $user): SecurityUser
    {
        if (!$user instanceof SecurityUser) {
            throw new UnsupportedUserException();
        }

        try {
            return SecurityUser::fromUser($this->users->get(UserId::fromString($user->id())));
        } catch (UserNotFound) {
            throw new UserNotFoundException();
        }
    }

    public function supportsClass(string $class): bool
    {
        return SecurityUser::class === $class;
    }
}
