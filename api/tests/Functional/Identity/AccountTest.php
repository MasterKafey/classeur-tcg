<?php

declare(strict_types=1);

namespace App\Tests\Functional\Identity;

use App\Identity\Domain\Email;
use App\Identity\Domain\Port\UserRepository;
use App\Identity\Domain\Port\VerificationTokenRepository;
use App\Tests\Functional\ApiTestCase;

final class AccountTest extends ApiTestCase
{
    public function test_account_routes_need_a_session(): void
    {
        $this->client->request('PATCH', '/api/me', server: ['CONTENT_TYPE' => 'application/json'], content: '{}');
        $this->assertProblem(401, 'unauthenticated');

        $this->postJson('/api/me/password', ['currentPassword' => 'x', 'newPassword' => 'y']);
        $this->assertProblem(401, 'unauthenticated');

        $this->client->request('GET', '/api/me/export');
        $this->assertProblem(401, 'unauthenticated');

        $this->postJson('/api/me/delete', ['currentPassword' => 'x']);
        $this->assertProblem(401, 'unauthenticated');
    }

    public function test_the_profile_can_be_updated(): void
    {
        $this->registerAndConfirm('jean@exemple.fr');
        $this->login('jean@exemple.fr');

        $me = $this->patchJson('/api/me', ['displayName' => ' Jeanne ', 'cardLanguage' => 'en']);

        self::assertResponseStatusCodeSame(200);
        self::assertSame('Jeanne', $me['displayName']);
        self::assertSame('en', $me['cardLanguage']);
        self::assertSame('jean@exemple.fr', $me['email']);

        $this->client->request('GET', '/api/me');
        self::assertResponseStatusCodeSame(200);
        self::assertSame('Jeanne', $this->responseJson()['displayName']);
        self::assertSame('en', $this->responseJson()['cardLanguage']);
    }

    public function test_a_partial_update_keeps_the_other_field(): void
    {
        $this->registerAndConfirm('jean@exemple.fr');
        $this->login('jean@exemple.fr');

        $me = $this->patchJson('/api/me', ['cardLanguage' => 'de']);

        self::assertResponseStatusCodeSame(200);
        self::assertSame('Jean', $me['displayName']);
        self::assertSame('de', $me['cardLanguage']);
    }

    public function test_invalid_profile_values_are_rejected(): void
    {
        $this->registerAndConfirm('jean@exemple.fr');
        $this->login('jean@exemple.fr');

        $this->patchJson('/api/me', ['displayName' => 'J']);
        $this->assertProblem(422, 'validation_failed');
        self::assertSame(['field' => 'displayName', 'code' => 'invalid_display_name'], $this->firstViolation());

        $this->patchJson('/api/me', ['cardLanguage' => 'xx']);
        $this->assertProblem(422, 'validation_failed');
        self::assertSame(['field' => 'cardLanguage', 'code' => 'invalid_card_language'], $this->firstViolation());
    }

    public function test_patch_must_be_json(): void
    {
        $this->registerAndConfirm('jean@exemple.fr');
        $this->login('jean@exemple.fr');

        $this->client->request('PATCH', '/api/me', content: 'displayName=Jeanne');

        $this->assertProblem(415, 'json_required');
    }

    public function test_the_password_can_be_changed(): void
    {
        $this->registerAndConfirm('jean@exemple.fr');
        $this->login('jean@exemple.fr');

        $this->postJson('/api/me/password', ['currentPassword' => self::PASSWORD, 'newPassword' => 'un-autre-mot-de-passe']);
        self::assertResponseStatusCodeSame(204);

        $this->postJson('/api/auth/logout');
        $this->login('jean@exemple.fr', self::PASSWORD);
        $this->assertProblem(401, 'invalid_credentials');
        $this->login('jean@exemple.fr', 'un-autre-mot-de-passe');
        self::assertResponseStatusCodeSame(200);
    }

    public function test_changing_the_password_is_not_recorded_as_a_login(): void
    {
        $this->registerAndConfirm('jean@exemple.fr');
        $this->login('jean@exemple.fr');
        $users = static::getContainer()->get(UserRepository::class);
        $user = $users->findByEmail(Email::fromString('jean@exemple.fr'));
        self::assertNotNull($user);
        $before = new \DateTimeImmutable('2026-01-01 10:00:00+00:00');
        $user->recordLogin($before);
        $users->save($user);

        $this->postJson('/api/me/password', ['currentPassword' => self::PASSWORD, 'newPassword' => 'un-autre-mot-de-passe']);
        self::assertResponseStatusCodeSame(204);

        $users = static::getContainer()->get(UserRepository::class);
        self::assertEquals($before, $users->getFresh($user->id())->lastLoginAt(), 'the session renewal is not a login');

        // A real sign-in still is.
        $this->postJson('/api/auth/logout');
        $this->login('jean@exemple.fr', 'un-autre-mot-de-passe');
        self::assertResponseStatusCodeSame(200);
        $users = static::getContainer()->get(UserRepository::class);
        self::assertGreaterThan($before, $users->getFresh($user->id())->lastLoginAt());
    }

    public function test_a_wrong_current_password_is_refused(): void
    {
        $this->registerAndConfirm('jean@exemple.fr');
        $this->login('jean@exemple.fr');

        $this->postJson('/api/me/password', ['currentPassword' => 'mauvais-mot-de-passe', 'newPassword' => 'un-autre-mot-de-passe']);

        $this->assertProblem(401, 'invalid_credentials');
        // The session is still valid: only the operation was refused.
        $this->client->request('GET', '/api/me');
        self::assertResponseStatusCodeSame(200);
    }

    public function test_current_password_checks_are_limited_to_five_per_user_and_ip(): void
    {
        $this->registerAndConfirm('jean@exemple.fr');
        $this->login('jean@exemple.fr');

        for ($attempt = 1; $attempt <= 3; ++$attempt) {
            $this->postJson('/api/me/password', ['currentPassword' => 'mauvais-mot-de-passe', 'newPassword' => 'un-autre-mot-de-passe']);
            $this->assertProblem(401, 'invalid_credentials');
        }
        for ($attempt = 4; $attempt <= 5; ++$attempt) {
            $this->postJson('/api/me/delete', ['currentPassword' => 'mauvais-mot-de-passe']);
            $this->assertProblem(401, 'invalid_credentials');
        }

        // The bucket is shared by both routes and counts every attempt, even a correct one.
        $this->postJson('/api/me/delete', ['currentPassword' => self::PASSWORD]);
        $this->assertProblem(429, 'too_many_requests');
        $this->postJson('/api/me/password', ['currentPassword' => self::PASSWORD, 'newPassword' => 'un-autre-mot-de-passe']);
        $this->assertProblem(429, 'too_many_requests');
    }

    public function test_a_weak_new_password_is_rejected(): void
    {
        $this->registerAndConfirm('jean@exemple.fr');
        $this->login('jean@exemple.fr');

        $this->postJson('/api/me/password', ['currentPassword' => self::PASSWORD, 'newPassword' => 'court']);

        $this->assertProblem(422, 'validation_failed');
        self::assertSame(['field' => 'newPassword', 'code' => 'invalid_password'], $this->firstViolation());
    }

    public function test_the_export_is_a_download_without_the_password_hash(): void
    {
        $this->registerAndConfirm('jean@exemple.fr');
        $this->login('jean@exemple.fr');

        $this->client->request('GET', '/api/me/export');

        self::assertResponseStatusCodeSame(200);
        self::assertResponseHeaderSame('Content-Disposition', 'attachment; filename="classeur-export.json"');
        self::assertStringStartsWith('application/json', (string) $this->client->getResponse()->headers->get('Content-Type'));
        $export = $this->responseJson();
        self::assertArrayHasKey('identity', $export);
        $identity = $export['identity'];
        self::assertIsArray($identity);
        self::assertSame(['email', 'displayName', 'handle', 'profilePublic', 'cardLanguage', 'createdAt', 'confirmedAt', 'lastLoginAt'], array_keys($identity));
        self::assertSame('jean@exemple.fr', $identity['email']);
        self::assertNotNull($identity['confirmedAt']);
        self::assertStringNotContainsString('$argon', (string) $this->client->getResponse()->getContent());
        self::assertStringNotContainsString('password', strtolower((string) $this->client->getResponse()->getContent()));
    }

    public function test_deleting_the_account_removes_it_with_its_tokens_and_ends_the_session(): void
    {
        $this->registerAndConfirm('jean@exemple.fr');
        $this->login('jean@exemple.fr');

        $this->postJson('/api/me/delete', ['currentPassword' => self::PASSWORD]);

        self::assertResponseStatusCodeSame(204);
        $this->client->request('GET', '/api/me');
        $this->assertProblem(401, 'unauthenticated');
        self::assertNull(static::getContainer()->get(UserRepository::class)->findByEmail(Email::fromString('jean@exemple.fr')));
        $this->login('jean@exemple.fr');
        $this->assertProblem(401, 'invalid_credentials');
    }

    public function test_deleting_the_account_removes_its_verification_tokens(): void
    {
        $this->register('jean@exemple.fr');
        $token = $this->confirmationToken();
        $this->postJson('/api/auth/confirm-email', ['token' => $token]);
        self::assertResponseStatusCodeSame(204);
        $tokens = static::getContainer()->get(VerificationTokenRepository::class);
        self::assertNotNull($tokens->findByHash(hash('sha256', $token)));
        $this->login('jean@exemple.fr');

        $this->postJson('/api/me/delete', ['currentPassword' => self::PASSWORD]);

        self::assertResponseStatusCodeSame(204);
        self::assertNull(static::getContainer()->get(VerificationTokenRepository::class)->findByHash(hash('sha256', $token)));
        $this->postJson('/api/auth/confirm-email', ['token' => $token]);
        $this->assertProblem(400, 'invalid_token');
    }

    public function test_deleting_requires_the_right_password(): void
    {
        $this->registerAndConfirm('jean@exemple.fr');
        $this->login('jean@exemple.fr');

        $this->postJson('/api/me/delete', ['currentPassword' => 'mauvais-mot-de-passe']);

        $this->assertProblem(401, 'invalid_credentials');
        self::assertNotNull(static::getContainer()->get(UserRepository::class)->findByEmail(Email::fromString('jean@exemple.fr')));
    }

    public function test_the_last_administrator_cannot_delete_their_account(): void
    {
        $this->registerConfirmAndPromote('admin@exemple.fr');
        $this->login('admin@exemple.fr');

        $this->postJson('/api/me/delete', ['currentPassword' => self::PASSWORD]);

        $this->assertProblem(409, 'last_admin');
        self::assertNotNull(static::getContainer()->get(UserRepository::class)->findByEmail(Email::fromString('admin@exemple.fr')));
    }

    public function test_the_handle_and_the_profile_visibility_can_be_updated(): void
    {
        $this->registerAndConfirm('jean@exemple.fr');
        $this->login('jean@exemple.fr');

        $me = $this->patchJson('/api/me', ['handle' => 'mon-pseudo', 'profilePublic' => true]);

        self::assertResponseStatusCodeSame(200);
        self::assertSame('mon-pseudo', $me['handle']);
        self::assertTrue($me['profilePublic']);

        $this->client->request('GET', '/api/me');
        self::assertSame('mon-pseudo', $this->responseJson()['handle']);
        self::assertTrue($this->responseJson()['profilePublic']);

        $me = $this->patchJson('/api/me', ['profilePublic' => false]);
        self::assertResponseStatusCodeSame(200);
        self::assertSame('mon-pseudo', $me['handle']);
        self::assertFalse($me['profilePublic']);
    }

    public function test_the_handle_of_another_account_is_taken(): void
    {
        $this->registerAndConfirm('paul@exemple.fr');
        $this->login('paul@exemple.fr');
        $this->patchJson('/api/me', ['handle' => 'etoily']);
        self::assertResponseStatusCodeSame(200);

        $this->client->getCookieJar()->clear();
        $this->postJson('/api/auth/register', ['email' => 'jean@exemple.fr', 'displayName' => 'Jean', 'password' => self::PASSWORD]);
        $this->postJson('/api/auth/confirm-email', ['token' => $this->confirmationToken()]);
        $this->login('jean@exemple.fr');

        $this->patchJson('/api/me', ['handle' => 'etoily', 'displayName' => 'Jeanne']);

        $this->assertProblem(409, 'handle_taken');
        $this->client->request('GET', '/api/me');
        self::assertSame('Jean', $this->responseJson()['displayName'], 'a refused request changes nothing');
        self::assertNotSame('etoily', $this->responseJson()['handle']);
    }

    public function test_an_invalid_handle_is_rejected(): void
    {
        $this->registerAndConfirm('jean@exemple.fr');
        $this->login('jean@exemple.fr');

        $this->patchJson('/api/me', ['handle' => 'Admin!']);
        $this->assertProblem(422, 'validation_failed');
        self::assertSame(['field' => 'handle', 'code' => 'invalid_handle'], $this->firstViolation());

        $this->patchJson('/api/me', ['handle' => 'admin']);
        $this->assertProblem(422, 'validation_failed');
        self::assertSame(['field' => 'handle', 'code' => 'invalid_handle'], $this->firstViolation());
    }

    public function test_handle_changes_are_limited_to_ten_per_hour(): void
    {
        $this->registerAndConfirm('jean@exemple.fr');
        $this->login('jean@exemple.fr');

        for ($i = 1; $i <= 10; ++$i) {
            $this->patchJson('/api/me', ['handle' => 'pseudo-'.$i]);
            self::assertResponseStatusCodeSame(200);
        }
        // Sending the current handle again, or other fields only, is not a change.
        $this->patchJson('/api/me', ['handle' => 'pseudo-10', 'profilePublic' => true]);
        self::assertResponseStatusCodeSame(200);
        $this->patchJson('/api/me', ['displayName' => 'Jeanne']);
        self::assertResponseStatusCodeSame(200);

        $this->patchJson('/api/me', ['handle' => 'pseudo-11']);

        $this->assertProblem(429, 'too_many_requests');
        $this->client->request('GET', '/api/me');
        self::assertSame('pseudo-10', $this->responseJson()['handle']);
    }
}
