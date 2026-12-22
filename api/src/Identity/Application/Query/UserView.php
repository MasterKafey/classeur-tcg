<?php

declare(strict_types=1);

namespace App\Identity\Application\Query;

use App\Identity\Domain\Role;
use App\Identity\Domain\User;

/**
 * Read model of a user for the administration: no secret, only what an administrator needs.
 */
final readonly class UserView
{
    /**
     * @param list<string> $roles
     */
    public function __construct(
        public string $id,
        public string $email,
        public string $displayName,
        public array $roles,
        public string $status,
        public string $createdAt,
        public ?string $lastLoginAt,
    ) {
    }

    public static function fromUser(User $user): self
    {
        return new self(
            $user->id()->toString(),
            $user->email()->toString(),
            $user->displayName()->toString(),
            array_map(static fn (Role $role): string => $role->value, $user->roles()),
            $user->status()->value,
            $user->createdAt()->format(\DateTimeInterface::ATOM),
            $user->lastLoginAt()?->format(\DateTimeInterface::ATOM),
        );
    }
}
