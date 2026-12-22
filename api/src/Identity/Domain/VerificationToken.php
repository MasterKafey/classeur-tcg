<?php

declare(strict_types=1);

namespace App\Identity\Domain;

use App\Identity\Domain\Exception\InvalidToken;

final class VerificationToken
{
    private ?\DateTimeImmutable $consumedAt = null;

    private function __construct(
        private readonly VerificationTokenId $id,
        private readonly UserId $userId,
        private readonly TokenPurpose $purpose,
        private readonly string $hash,
        private readonly \DateTimeImmutable $createdAt,
        private readonly \DateTimeImmutable $expiresAt,
    ) {
    }

    public static function issue(
        VerificationTokenId $id,
        UserId $userId,
        TokenPurpose $purpose,
        string $hash,
        \DateTimeImmutable $now,
    ): self {
        $lifetime = match ($purpose) {
            TokenPurpose::EmailConfirmation => '+48 hours',
            TokenPurpose::PasswordReset => '+1 hour',
        };

        return new self($id, $userId, $purpose, $hash, $now, $now->modify($lifetime));
    }

    public function id(): VerificationTokenId
    {
        return $this->id;
    }

    public function userId(): UserId
    {
        return $this->userId;
    }

    public function purpose(): TokenPurpose
    {
        return $this->purpose;
    }

    public function hash(): string
    {
        return $this->hash;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function expiresAt(): \DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function consumedAt(): ?\DateTimeImmutable
    {
        return $this->consumedAt;
    }

    public function isUsableAt(\DateTimeImmutable $now): bool
    {
        return null === $this->consumedAt && $now < $this->expiresAt;
    }

    public function consume(\DateTimeImmutable $now): void
    {
        if (!$this->isUsableAt($now)) {
            throw new InvalidToken();
        }

        $this->consumedAt = $now;
    }
}
