<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Domain;

use App\Identity\Domain\Exception\InvalidToken;
use App\Identity\Domain\TokenPurpose;
use App\Identity\Domain\UserId;
use App\Identity\Domain\VerificationToken;
use App\Identity\Domain\VerificationTokenId;
use App\Tests\Shared\FrozenClock;
use PHPUnit\Framework\TestCase;

final class VerificationTokenTest extends TestCase
{
    private function issue(TokenPurpose $purpose, \DateTimeImmutable $now): VerificationToken
    {
        return VerificationToken::issue(VerificationTokenId::generate(), UserId::generate(), $purpose, 'hash', $now);
    }

    public function test_email_confirmation_expires_after_48_hours(): void
    {
        $clock = new FrozenClock('2026-01-01 10:00:00');
        $token = $this->issue(TokenPurpose::EmailConfirmation, $clock->now());

        self::assertEquals(new \DateTimeImmutable('2026-01-03 10:00:00'), $token->expiresAt());
        self::assertSame('hash', $token->hash());
        self::assertSame(TokenPurpose::EmailConfirmation, $token->purpose());
        self::assertNull($token->consumedAt());
    }

    public function test_password_reset_expires_after_one_hour(): void
    {
        $clock = new FrozenClock('2026-01-01 10:00:00');
        $token = $this->issue(TokenPurpose::PasswordReset, $clock->now());

        self::assertEquals(new \DateTimeImmutable('2026-01-01 11:00:00'), $token->expiresAt());
    }

    public function test_it_is_usable_until_the_exact_expiry_instant(): void
    {
        $clock = new FrozenClock('2026-01-01 10:00:00');
        $token = $this->issue(TokenPurpose::PasswordReset, $clock->now());

        self::assertTrue($token->isUsableAt($clock->now()));
        self::assertTrue($token->isUsableAt(new \DateTimeImmutable('2026-01-01 10:59:59')));
        self::assertFalse($token->isUsableAt(new \DateTimeImmutable('2026-01-01 11:00:00')));
        self::assertFalse($token->isUsableAt(new \DateTimeImmutable('2026-01-01 11:00:01')));
    }

    public function test_consume_marks_it_used(): void
    {
        $clock = new FrozenClock();
        $token = $this->issue(TokenPurpose::EmailConfirmation, $clock->now());

        $token->consume($clock->now());

        self::assertSame($clock->now(), $token->consumedAt());
        self::assertFalse($token->isUsableAt($clock->now()));
    }

    public function test_consume_twice_fails(): void
    {
        $clock = new FrozenClock();
        $token = $this->issue(TokenPurpose::EmailConfirmation, $clock->now());
        $token->consume($clock->now());

        $this->expectException(InvalidToken::class);

        $token->consume($clock->now());
    }

    public function test_consume_after_expiry_fails_and_stays_unconsumed(): void
    {
        $clock = new FrozenClock();
        $token = $this->issue(TokenPurpose::EmailConfirmation, $clock->now());
        $clock->advance('+49 hours');

        try {
            $token->consume($clock->now());
            self::fail('InvalidToken expected');
        } catch (InvalidToken) {
            self::assertNull($token->consumedAt());
        }
    }
}
