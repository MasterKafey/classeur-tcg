<?php

declare(strict_types=1);

namespace App\Tests\Contract\Identity;

use App\Identity\Domain\Port\VerificationTokenRepository;
use App\Identity\Domain\TokenPurpose;
use App\Identity\Domain\UserId;
use App\Identity\Domain\VerificationToken;
use App\Identity\Domain\VerificationTokenId;

/**
 * Behaviour every VerificationTokenRepository implementation must honour.
 */
trait VerificationTokenRepositoryContract
{
    abstract protected function tokenRepository(): VerificationTokenRepository;

    protected function forgetLoadedTokens(): void
    {
    }

    private function issue(UserId $userId, TokenPurpose $purpose, string $hash): VerificationToken
    {
        return VerificationToken::issue(
            VerificationTokenId::generate(),
            $userId,
            $purpose,
            $hash,
            new \DateTimeImmutable('2026-01-01 10:00:00+00:00'),
        );
    }

    public function test_save_then_find_by_hash_round_trips_every_field(): void
    {
        $repository = $this->tokenRepository();
        $token = $this->issue(UserId::generate(), TokenPurpose::PasswordReset, hash('sha256', 'abc'));
        $repository->save($token);
        $this->forgetLoadedTokens();

        $loaded = $repository->findByHash(hash('sha256', 'abc'));

        self::assertNotNull($loaded);
        self::assertTrue($token->id()->equals($loaded->id()));
        self::assertTrue($token->userId()->equals($loaded->userId()));
        self::assertSame(TokenPurpose::PasswordReset, $loaded->purpose());
        self::assertEquals(new \DateTimeImmutable('2026-01-01 10:00:00+00:00'), $loaded->createdAt());
        self::assertEquals(new \DateTimeImmutable('2026-01-01 11:00:00+00:00'), $loaded->expiresAt());
        self::assertNull($loaded->consumedAt());
    }

    public function test_find_unknown_hash_returns_null(): void
    {
        self::assertNull($this->tokenRepository()->findByHash(hash('sha256', 'inconnu')));
    }

    public function test_saving_a_consumed_token_persists_the_consumption(): void
    {
        $repository = $this->tokenRepository();
        $token = $this->issue(UserId::generate(), TokenPurpose::EmailConfirmation, hash('sha256', 'abc'));
        $repository->save($token);
        $token->consume(new \DateTimeImmutable('2026-01-01 10:30:00+00:00'));
        $repository->save($token);
        $this->forgetLoadedTokens();

        $loaded = $repository->findByHash(hash('sha256', 'abc'));

        self::assertNotNull($loaded);
        self::assertEquals(new \DateTimeImmutable('2026-01-01 10:30:00+00:00'), $loaded->consumedAt());
    }

    public function test_consume_wins_once_and_persists_the_consumption(): void
    {
        $repository = $this->tokenRepository();
        $token = $this->issue(UserId::generate(), TokenPurpose::PasswordReset, hash('sha256', 'abc'));
        $repository->save($token);
        $now = new \DateTimeImmutable('2026-01-01 10:30:00+00:00');

        self::assertTrue($repository->consume($token, $now));
        self::assertEquals($now, $token->consumedAt());
        $this->forgetLoadedTokens();

        $loaded = $repository->findByHash(hash('sha256', 'abc'));
        self::assertNotNull($loaded);
        self::assertEquals($now, $loaded->consumedAt());
    }

    public function test_consume_loses_when_the_token_was_already_consumed(): void
    {
        $repository = $this->tokenRepository();
        $token = $this->issue(UserId::generate(), TokenPurpose::PasswordReset, hash('sha256', 'abc'));
        $repository->save($token);
        $first = new \DateTimeImmutable('2026-01-01 10:30:00+00:00');
        self::assertTrue($repository->consume($token, $first));
        $this->forgetLoadedTokens();

        $rival = $repository->findByHash(hash('sha256', 'abc'));
        self::assertNotNull($rival);

        self::assertFalse($repository->consume($rival, new \DateTimeImmutable('2026-01-01 10:31:00+00:00')));
        $this->forgetLoadedTokens();
        $loaded = $repository->findByHash(hash('sha256', 'abc'));
        self::assertNotNull($loaded);
        self::assertEquals($first, $loaded->consumedAt());
    }

    public function test_remove_for_user_without_purpose_removes_every_token_of_that_user_only(): void
    {
        $repository = $this->tokenRepository();
        $user = UserId::generate();
        $other = UserId::generate();
        $repository->save($this->issue($user, TokenPurpose::EmailConfirmation, 'h1'));
        $repository->save($this->issue($user, TokenPurpose::PasswordReset, 'h2'));
        $repository->save($this->issue($other, TokenPurpose::PasswordReset, 'h3'));

        $repository->removeForUser($user);
        $this->forgetLoadedTokens();

        self::assertNull($repository->findByHash('h1'));
        self::assertNull($repository->findByHash('h2'));
        self::assertNotNull($repository->findByHash('h3'));
    }

    public function test_remove_expired_before_removes_only_the_tokens_expired_before_the_limit(): void
    {
        $repository = $this->tokenRepository();
        $userId = UserId::generate();
        // A reset link lives one hour: issued at 10:00, it expires at 11:00.
        $repository->save(VerificationToken::issue(VerificationTokenId::generate(), $userId, TokenPurpose::PasswordReset, 'expire-a-11h', new \DateTimeImmutable('2026-01-01 10:00:00+00:00')));
        $repository->save(VerificationToken::issue(VerificationTokenId::generate(), $userId, TokenPurpose::PasswordReset, 'expire-a-13h', new \DateTimeImmutable('2026-01-01 12:00:00+00:00')));

        self::assertSame(1, $repository->removeExpiredBefore(new \DateTimeImmutable('2026-01-01 12:00:00+00:00')));
        $this->forgetLoadedTokens();

        self::assertNull($repository->findByHash('expire-a-11h'));
        self::assertNotNull($repository->findByHash('expire-a-13h'));
    }

    public function test_remove_for_user_can_spare_one_token(): void
    {
        $repository = $this->tokenRepository();
        $user = UserId::generate();
        $kept = $this->issue($user, TokenPurpose::PasswordReset, 'h1');
        $repository->save($kept);
        $repository->save($this->issue($user, TokenPurpose::PasswordReset, 'h2'));

        $repository->removeForUser($user, TokenPurpose::PasswordReset, $kept->id());
        $this->forgetLoadedTokens();

        self::assertNotNull($repository->findByHash('h1'));
        self::assertNull($repository->findByHash('h2'));
    }

    public function test_remove_for_user_with_purpose_keeps_the_other_purposes(): void
    {
        $repository = $this->tokenRepository();
        $user = UserId::generate();
        $repository->save($this->issue($user, TokenPurpose::EmailConfirmation, 'h1'));
        $repository->save($this->issue($user, TokenPurpose::PasswordReset, 'h2'));

        $repository->removeForUser($user, TokenPurpose::PasswordReset);
        $this->forgetLoadedTokens();

        self::assertNotNull($repository->findByHash('h1'));
        self::assertNull($repository->findByHash('h2'));
    }
}
