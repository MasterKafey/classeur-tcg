<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Infrastructure;

use App\Identity\Infrastructure\Security\SecurityUser;
use App\Tests\Identity\UserFactory;
use PHPUnit\Framework\TestCase;

final class SecurityUserTest extends TestCase
{
    /**
     * @param list<string> $roles
     */
    private function user(string $status = 'active', array $roles = ['ROLE_USER'], string $hash = 'hash-1'): SecurityUser
    {
        return new SecurityUser(
            '0197c4e0-5f3a-7b2c-9d1e-8a4b6c2d1e0f',
            'jeanne.secret@exemple.fr',
            'Jeanne Secrète',
            'jeanne-secrete',
            true,
            'fr',
            $roles,
            new \DateTimeImmutable('2026-01-01 10:00:00+00:00'),
            $status,
            $hash,
        );
    }

    private function roundTrip(SecurityUser $user): SecurityUser
    {
        $copy = unserialize(serialize($user));
        self::assertInstanceOf(SecurityUser::class, $copy);

        return $copy;
    }

    public function test_the_session_keeps_no_personal_data_nor_password_hash(): void
    {
        $serialized = serialize($this->user(hash: 'argon-hash-value'));

        self::assertStringNotContainsString('jeanne.secret@exemple.fr', $serialized);
        self::assertStringNotContainsString('Jeanne Secrète', $serialized);
        self::assertStringNotContainsString('jeanne-secrete', $serialized);
        self::assertStringNotContainsString('argon-hash-value', $serialized);
        self::assertStringContainsString('0197c4e0-5f3a-7b2c-9d1e-8a4b6c2d1e0f', $serialized);
    }

    public function test_the_session_copy_keeps_the_id_for_the_refresh(): void
    {
        self::assertSame('0197c4e0-5f3a-7b2c-9d1e-8a4b6c2d1e0f', $this->roundTrip($this->user())->id());
    }

    public function test_a_session_copy_equals_the_unchanged_fresh_account(): void
    {
        self::assertTrue($this->roundTrip($this->user())->isEqualTo($this->user()));
    }

    public function test_a_session_copy_detects_a_password_change(): void
    {
        self::assertFalse($this->roundTrip($this->user())->isEqualTo($this->user(hash: 'hash-2')));
    }

    public function test_a_session_copy_detects_a_status_change(): void
    {
        self::assertFalse($this->roundTrip($this->user())->isEqualTo($this->user(status: 'blocked')));
    }

    public function test_a_session_copy_detects_a_role_change_but_not_the_role_order(): void
    {
        $session = $this->roundTrip($this->user(roles: ['ROLE_USER', 'ROLE_ADMIN']));

        self::assertFalse($session->isEqualTo($this->user(roles: ['ROLE_USER'])));
        self::assertTrue($session->isEqualTo($this->user(roles: ['ROLE_ADMIN', 'ROLE_USER'])));
    }

    public function test_from_user_copies_the_account(): void
    {
        $user = SecurityUser::fromUser(UserFactory::active('jean@exemple.fr', admin: true));

        self::assertSame('jean@exemple.fr', $user->getUserIdentifier());
        self::assertSame('Jean', $user->displayName());
        self::assertContains('ROLE_ADMIN', $user->getRoles());
        self::assertSame('active', $user->status());
    }
}
