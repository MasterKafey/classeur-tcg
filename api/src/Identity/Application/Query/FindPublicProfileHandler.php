<?php

declare(strict_types=1);

namespace App\Identity\Application\Query;

use App\Identity\Domain\Exception\InvalidHandle;
use App\Identity\Domain\Handle;
use App\Identity\Domain\Port\UserRepository;
use App\Identity\Domain\UserStatus;
use App\Shared\Application\QueryHandler;

/**
 * Unknown, invalid, pending, blocked and private (for anyone but the owner) all give null alike: the caller
 * answers the same 404 and cannot tell them apart.
 */
final readonly class FindPublicProfileHandler implements QueryHandler
{
    public function __construct(private UserRepository $users)
    {
    }

    public function __invoke(FindPublicProfile $query): ?PublicProfileView
    {
        try {
            // Addresses are case-insensitive: /u/Manuel finds "manuel".
            $user = $this->users->findByHandle(Handle::fromString(strtolower($query->handle)));
        } catch (InvalidHandle) {
            return null;
        }

        if (null === $user || UserStatus::Active !== $user->status()) {
            return null;
        }

        $userId = $user->id()->toString();
        if (!$user->isProfilePublic() && $query->viewerId !== $userId) {
            return null;
        }

        return new PublicProfileView($userId, $user->handle()->toString(), $user->displayName()->toString(), $user->cardLanguage()->value);
    }
}
