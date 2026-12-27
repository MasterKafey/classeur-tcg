<?php

declare(strict_types=1);

namespace App\Identity\Application;

use App\Identity\Domain\Port\UserRepository;
use App\Identity\Domain\UserId;
use App\Shared\Application\PersonalData\PersonalDataContributor;

final readonly class IdentityPersonalData implements PersonalDataContributor
{
    public function __construct(private UserRepository $users)
    {
    }

    public function key(): string
    {
        return 'identity';
    }

    public function export(string $userId): array
    {
        $user = $this->users->get(UserId::fromString($userId));

        // The password hash is never exported.
        return [
            'email' => $user->email()->toString(),
            'displayName' => $user->displayName()->toString(),
            'handle' => $user->handle()->toString(),
            'profilePublic' => $user->isProfilePublic(),
            'cardLanguage' => $user->cardLanguage()->value,
            'createdAt' => $user->createdAt()->format(\DateTimeInterface::ATOM),
            'confirmedAt' => $user->confirmedAt()?->format(\DateTimeInterface::ATOM),
            'lastLoginAt' => $user->lastLoginAt()?->format(\DateTimeInterface::ATOM),
        ];
    }
}
