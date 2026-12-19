<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Security;

use App\Identity\Domain\Role;
use App\Identity\Domain\User;
use Symfony\Component\Security\Core\User\EquatableInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Snapshot of a User for the security layer. It is stored in the session and reloaded from the
 * database on each request: isEqualTo() compares id, password hash and status, so a password change
 * or a block makes every other session of the account end on its next request.
 */
final class SecurityUser implements UserInterface, PasswordAuthenticatedUserInterface, EquatableInterface
{
    private readonly string $passwordFingerprint;
    private readonly string $passwordHash;

    /**
     * @param list<string> $roles
     */
    public function __construct(
        private readonly string $id,
        private readonly string $email,
        private readonly string $displayName,
        private readonly string $cardLanguage,
        private readonly array $roles,
        private readonly \DateTimeImmutable $createdAt,
        private readonly string $status,
        #[\SensitiveParameter]
        string $passwordHash,
    ) {
        $this->passwordHash = $passwordHash;
        $this->passwordFingerprint = hash('crc32c', $passwordHash);
    }

    public static function fromUser(User $user): self
    {
        return new self(
            $user->id()->toString(),
            $user->email()->toString(),
            $user->displayName()->toString(),
            $user->cardLanguage()->value,
            array_map(static fn (Role $role): string => $role->value, $user->roles()),
            $user->createdAt(),
            $user->status()->value,
            $user->passwordHash()->toString(),
        );
    }

    public function id(): string
    {
        return $this->id;
    }

    public function email(): string
    {
        return $this->email;
    }

    public function displayName(): string
    {
        return $this->displayName;
    }

    public function cardLanguage(): string
    {
        return $this->cardLanguage;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function status(): string
    {
        return $this->status;
    }

    public function getUserIdentifier(): string
    {
        \assert('' !== $this->email);

        return $this->email;
    }

    public function getRoles(): array
    {
        return $this->roles;
    }

    public function getPassword(): string
    {
        return $this->passwordHash;
    }

    public function isEqualTo(UserInterface $user): bool
    {
        return $user instanceof self
            && $this->id === $user->id
            && self::sorted($this->roles) === self::sorted($user->roles)
            && $this->passwordFingerprint === $user->passwordFingerprint
            && $this->status === $user->status;
    }

    /**
     * @param list<string> $roles
     *
     * @return list<string>
     */
    private static function sorted(array $roles): array
    {
        sort($roles);

        return $roles;
    }

    /**
     * The password hash is not written to the session, only a fingerprint used to detect a change.
     *
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        return [
            'id' => $this->id,
            'email' => $this->email,
            'displayName' => $this->displayName,
            'cardLanguage' => $this->cardLanguage,
            'roles' => $this->roles,
            'createdAt' => $this->createdAt,
            'status' => $this->status,
            'passwordFingerprint' => $this->passwordFingerprint,
        ];
    }

    /**
     * @param array{id: string, email: string, displayName: string, cardLanguage: string, roles: list<string>, createdAt: \DateTimeImmutable, status: string, passwordFingerprint: string} $data
     */
    public function __unserialize(array $data): void
    {
        $this->id = $data['id'];
        $this->email = $data['email'];
        $this->displayName = $data['displayName'];
        $this->cardLanguage = $data['cardLanguage'];
        $this->roles = $data['roles'];
        $this->createdAt = $data['createdAt'];
        $this->status = $data['status'];
        $this->passwordFingerprint = $data['passwordFingerprint'];
        $this->passwordHash = '';
    }
}
