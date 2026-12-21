<?php

declare(strict_types=1);

namespace App\Tests\Identity\InMemory;

use App\Identity\Domain\Port\VerificationTokenRepository;
use App\Identity\Domain\TokenPurpose;
use App\Identity\Domain\UserId;
use App\Identity\Domain\VerificationToken;
use App\Identity\Domain\VerificationTokenId;

final class InMemoryVerificationTokenRepository implements VerificationTokenRepository
{
    /** @var array<string, VerificationToken> */
    private array $tokens = [];

    public function save(VerificationToken $token): void
    {
        $this->tokens[$token->id()->toString()] = $token;
    }

    public function findByHash(string $hash): ?VerificationToken
    {
        foreach ($this->tokens as $token) {
            if ($token->hash() === $hash) {
                return $token;
            }
        }

        return null;
    }

    public function consume(VerificationToken $token, \DateTimeImmutable $now): bool
    {
        if (null !== $token->consumedAt()) {
            return false;
        }

        $token->consume($now);

        return true;
    }

    public function removeForUser(UserId $userId, ?TokenPurpose $purpose = null, ?VerificationTokenId $except = null): void
    {
        foreach ($this->tokens as $key => $token) {
            if (null !== $except && $token->id()->equals($except)) {
                continue;
            }

            if ($token->userId()->equals($userId) && (null === $purpose || $token->purpose() === $purpose)) {
                unset($this->tokens[$key]);
            }
        }
    }

    public function removeExpiredBefore(\DateTimeImmutable $limit): int
    {
        $removed = 0;
        foreach ($this->tokens as $key => $token) {
            if ($token->expiresAt() < $limit) {
                unset($this->tokens[$key]);
                ++$removed;
            }
        }

        return $removed;
    }

    /**
     * @return list<VerificationToken>
     */
    public function all(): array
    {
        return array_values($this->tokens);
    }
}
