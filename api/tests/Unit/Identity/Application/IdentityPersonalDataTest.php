<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Application;

use App\Identity\Application\IdentityPersonalData;
use App\Tests\Identity\InMemory\InMemoryUserRepository;
use App\Tests\Identity\UserFactory;
use PHPUnit\Framework\TestCase;

final class IdentityPersonalDataTest extends TestCase
{
    public function test_it_exports_the_profile_and_never_the_password_hash(): void
    {
        $users = new InMemoryUserRepository();
        $user = UserFactory::active(handle: 'jean');
        $user->makeProfilePublic();
        $user->recordLogin(new \DateTimeImmutable('2026-02-03 04:05:06+00:00'));
        $users->save($user);
        $contributor = new IdentityPersonalData($users);

        $data = $contributor->export($user->id()->toString());

        self::assertSame('identity', $contributor->key());
        self::assertSame(
            [
                'email' => 'jean@exemple.fr',
                'displayName' => 'Jean',
                'handle' => 'jean',
                'profilePublic' => true,
                'cardLanguage' => 'fr',
                'createdAt' => '2026-01-01T10:00:00+00:00',
                'confirmedAt' => '2026-01-01T10:05:00+00:00',
                'lastLoginAt' => '2026-02-03T04:05:06+00:00',
            ],
            $data,
        );
        self::assertStringNotContainsString('hashed', (string) json_encode($data));
    }

    public function test_a_date_not_reached_yet_is_null(): void
    {
        $users = new InMemoryUserRepository();
        $user = UserFactory::active();
        $users->save($user);

        $data = (new IdentityPersonalData($users))->export($user->id()->toString());

        self::assertNull($data['lastLoginAt']);
    }
}
