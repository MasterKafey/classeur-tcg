<?php

declare(strict_types=1);

namespace App\Tests\Functional\Identity;

use App\Identity\Domain\Email;
use App\Identity\Domain\Port\UserRepository;
use App\Identity\Infrastructure\Security\EqualizeUnknownUserTimingListener;
use App\Tests\Functional\ApiTestCase;
use Symfony\Component\Security\Http\Event\CheckPassportEvent;
use Symfony\Component\Security\Http\EventListener\CheckCredentialsListener;

final class LoginTest extends ApiTestCase
{
    public function test_login_is_refused_before_the_email_is_confirmed(): void
    {
        $this->register('jean@exemple.fr');

        $this->login('jean@exemple.fr');

        $this->assertProblem(403, 'email_not_confirmed');
    }

    public function test_a_wrong_password_and_an_unknown_account_get_the_same_answer(): void
    {
        $this->registerAndConfirm('jean@exemple.fr');

        $this->login('jean@exemple.fr', 'mauvais-mot-de-passe');
        $this->assertProblem(401, 'invalid_credentials');

        $this->login('inconnu@exemple.fr');
        $this->assertProblem(401, 'invalid_credentials');

        $this->login('pas-un-email');
        $this->assertProblem(401, 'invalid_credentials');
    }

    public function test_the_wrong_status_is_not_disclosed_without_the_password(): void
    {
        $this->register('jean@exemple.fr');

        $this->login('jean@exemple.fr', 'mauvais-mot-de-passe');

        $this->assertProblem(401, 'invalid_credentials');
    }

    public function test_a_blocked_account_cannot_log_in(): void
    {
        $this->registerAndConfirm('jean@exemple.fr');
        $users = static::getContainer()->get(UserRepository::class);
        $user = $users->findByEmail(Email::fromString('jean@exemple.fr'));
        self::assertNotNull($user);
        $user->block();
        $users->save($user);

        $this->login('jean@exemple.fr');

        $this->assertProblem(403, 'account_blocked');
    }

    public function test_login_normalizes_the_email_and_returns_the_profile(): void
    {
        $this->registerAndConfirm('jean@exemple.fr');

        $this->login(' JEAN@Exemple.fr ');

        self::assertResponseStatusCodeSame(200);
        $me = $this->responseJson();
        self::assertSame('jean@exemple.fr', $me['email']);
        self::assertSame('Jean', $me['displayName']);
        self::assertSame('fr', $me['cardLanguage']);
        self::assertSame(['ROLE_USER'], $me['roles']);
        self::assertIsString($me['id']);
        self::assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $me['id']);
        self::assertIsString($me['createdAt']);
        self::assertSame($me['createdAt'], (new \DateTimeImmutable($me['createdAt']))->format(\DateTimeInterface::ATOM));
        self::assertArrayNotHasKey('password', $me);
    }

    public function test_login_records_the_last_login(): void
    {
        $this->registerAndConfirm('jean@exemple.fr');

        $this->login('jean@exemple.fr');

        $user = static::getContainer()->get(UserRepository::class)->findByEmail(Email::fromString('jean@exemple.fr'));
        self::assertNotNull($user?->lastLoginAt());
    }

    public function test_me_requires_a_session(): void
    {
        $this->client->request('GET', '/api/me');

        $this->assertProblem(401, 'unauthenticated');
    }

    public function test_me_returns_the_profile_then_logout_ends_the_session(): void
    {
        $this->registerAndConfirm('jean@exemple.fr');
        $this->login('jean@exemple.fr');

        $this->client->request('GET', '/api/me');
        self::assertResponseStatusCodeSame(200);
        self::assertSame('jean@exemple.fr', $this->responseJson()['email']);

        $this->postJson('/api/auth/logout');
        self::assertResponseStatusCodeSame(204);

        $this->client->request('GET', '/api/me');
        $this->assertProblem(401, 'unauthenticated');
    }

    public function test_a_session_is_dropped_when_the_account_gets_blocked(): void
    {
        $this->registerAndConfirm('jean@exemple.fr');
        $this->login('jean@exemple.fr');

        $users = static::getContainer()->get(UserRepository::class);
        $user = $users->findByEmail(Email::fromString('jean@exemple.fr'));
        self::assertNotNull($user);
        $user->block();
        $users->save($user);

        $this->client->request('GET', '/api/me');
        self::assertResponseStatusCodeSame(401);
    }

    public function test_the_timing_listener_runs_before_the_credentials_check_on_the_firewall_dispatcher(): void
    {
        $dispatcher = static::getContainer()->get('security.event_dispatcher.main');

        $listeners = $dispatcher->getListeners(CheckPassportEvent::class);
        $timing = null;
        $credentials = null;
        foreach ($listeners as $position => $listener) {
            $object = \is_array($listener) ? $listener[0] : null;
            if ($object instanceof EqualizeUnknownUserTimingListener) {
                $timing = $position;
            }
            if ($object instanceof CheckCredentialsListener) {
                $credentials = $position;
            }
        }

        self::assertNotNull($timing);
        self::assertNotNull($credentials);
        self::assertLessThan($credentials, $timing);
    }

    public function test_a_revoked_admin_loses_the_admin_role_on_the_next_request(): void
    {
        $this->registerAndConfirm('admin@exemple.fr');
        $users = static::getContainer()->get(UserRepository::class);
        $user = $users->findByEmail(Email::fromString('admin@exemple.fr'));
        self::assertNotNull($user);
        $user->grantAdmin();
        $users->save($user);

        $this->login('admin@exemple.fr');
        self::assertSame(['ROLE_USER', 'ROLE_ADMIN'], $this->responseJson()['roles']);

        $user = $users->findByEmail(Email::fromString('admin@exemple.fr'));
        self::assertNotNull($user);
        $user->revokeAdmin();
        $users->save($user);

        $this->client->request('GET', '/api/me');
        $this->assertProblem(401, 'unauthenticated');
    }

    public function test_the_session_cookie_is_http_only_and_same_site_lax(): void
    {
        $this->registerAndConfirm('jean@exemple.fr');

        $this->login('jean@exemple.fr');

        $cookie = $this->client->getResponse()->headers->getCookies()[0] ?? null;
        self::assertNotNull($cookie);
        // The test environment uses a mock session storage whose cookie name is fixed: check the configured name.
        self::assertSame('classeur_session', static::getContainer()->getParameter('session.storage.options')['name']);
        self::assertTrue($cookie->isHttpOnly());
        self::assertSame('lax', $cookie->getSameSite());
        self::assertGreaterThan(time() + 29 * 86400, $cookie->getExpiresTime());
    }
}
