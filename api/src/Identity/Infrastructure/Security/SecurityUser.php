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
        private readonly string $handle,
        private readonly bool $profilePublic,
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
            $user->handle()->toString(),
            $user->isProfilePublic(),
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

    public function handle(): string
    {
        return $this->handle;
    }

    public function isProfilePublic(): bool
    {
        return $this->profilePublic;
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
     * The session keeps only what the firewall needs to reload and compare the account: its id, roles,
     * status and a fingerprint of the password hash. Neither the hash nor personal data (e-mail, display
     * name) are written to the session table; the user is refreshed from the database on each request.
     *
     * @return array{id: string, roles: list<string>, status: string, passwordFingerprint: string}
     */
    public function __serialize(): array
    {
        return [
            'id' => $this->id,
            'roles' => $this->roles,
            'status' => $this->status,
            'passwordFingerprint' => $this->passwordFingerprint,
        ];
    }

    /**
     * @param array{id: string, roles: list<string>, status: string, passwordFingerprint: string} $data
     */
    public function __unserialize(array $data): void
    {
        $this->id = $data['id'];
        $this->roles = $data['roles'];
        $this->status = $data['status'];
        $this->passwordFingerprint = $data['passwordFingerprint'];
        $this->email = '';
        $this->displayName = '';
        $this->handle = '';
        $this->profilePublic = false;
        $this->cardLanguage = '';
        $this->createdAt = new \DateTimeImmutable('@0');
        $this->passwordHash = '';
    }
}
