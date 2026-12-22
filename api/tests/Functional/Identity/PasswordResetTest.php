<?php

declare(strict_types=1);

namespace App\Tests\Functional\Identity;

use App\Identity\Application\Command\RequestPasswordReset;
use App\Identity\Domain\Email;
use App\Identity\Domain\Port\UserRepository;
use App\Shared\Application\AsyncCommandBus;
use App\Tests\Functional\ApiTestCase;
use App\Tests\Shared\SpyAsyncCommandBus;
use Doctrine\DBAL\Connection;

final class PasswordResetTest extends ApiTestCase
{
    private const NEW_PASSWORD = 'un-autre-mot-de-passe';

    private function requestReset(string $email): void
    {
        $this->postJson('/api/auth/password-reset/request', ['email' => $email]);
    }

    private function resetToken(): string
    {
        self::assertSame(1, preg_match('/reinitialiser-mot-de-passe\?token=([A-Za-z0-9_%.-]+)/', (string) $this->lastEmail(1)->getHtmlBody(), $matches));

        return urldecode($matches[1]);
    }

    public function test_a_reset_request_for_a_known_email_sends_a_reset_link(): void
    {
        $this->registerAndConfirm('jean@exemple.fr');

        $this->requestReset('jean@exemple.fr');

        self::assertResponseStatusCodeSame(202);
        self::assertQueuedEmailCount(2);
        self::assertStringContainsString('/reinitialiser-mot-de-passe?token=', (string) $this->lastEmail(1)->getHtmlBody());
    }

    public function test_the_request_only_queues_a_command_for_known_and_unknown_emails_alike(): void
    {
        $this->registerAndConfirm('jean@exemple.fr');
        $spy = new SpyAsyncCommandBus();
        static::getContainer()->set(AsyncCommandBus::class, $spy);
        $connection = static::getContainer()->get(Connection::class);
        $tokensBefore = $connection->fetchOne('SELECT COUNT(*) FROM identity_verification_token');

        foreach (['jean@exemple.fr', 'inconnu@exemple.fr'] as $email) {
            $this->client->disableReboot();
            $this->requestReset($email);
            self::assertResponseStatusCodeSame(202);
        }

        self::assertEquals([new RequestPasswordReset('jean@exemple.fr'), new RequestPasswordReset('inconnu@exemple.fr')], $spy->dispatched);
        self::assertSame($tokensBefore, $connection->fetchOne('SELECT COUNT(*) FROM identity_verification_token'));
        // Registration only: nothing was looked up or sent while answering.
        self::assertQueuedEmailCount(1);
    }

    public function test_an_unknown_email_gets_the_same_answer_and_nothing_is_sent(): void
    {
        $this->requestReset('inconnu@exemple.fr');

        self::assertResponseStatusCodeSame(202);
        self::assertSame('', (string) $this->client->getResponse()->getContent());
        self::assertQueuedEmailCount(0);
    }

    public function test_a_blocked_account_gets_the_same_answer_and_nothing_is_sent(): void
    {
        $this->registerAndConfirm('jean@exemple.fr');
        $users = static::getContainer()->get(UserRepository::class);
        $user = $users->findByEmail(Email::fromString('jean@exemple.fr'));
        self::assertNotNull($user);
        $user->block();
        $users->save($user);

        $this->requestReset('jean@exemple.fr');

        self::assertResponseStatusCodeSame(202);
        // Only the registration e-mail was sent.
        self::assertQueuedEmailCount(1);
    }

    public function test_a_malformed_email_is_a_validation_error(): void
    {
        $this->requestReset('pas-un-email');

        $this->assertProblem(422, 'validation_failed');
        self::assertSame(['field' => 'email', 'code' => 'invalid_email'], $this->firstViolation());
    }

    public function test_the_fourth_request_for_the_same_email_in_an_hour_is_throttled(): void
    {
        for ($attempt = 1; $attempt <= 3; ++$attempt) {
            $this->requestReset('jean@exemple.fr');
            self::assertResponseStatusCodeSame(202);
        }

        $this->requestReset('jean@exemple.fr');

        $this->assertProblem(429, 'too_many_requests');
    }

    public function test_the_eleventh_request_from_one_ip_in_an_hour_is_throttled(): void
    {
        for ($attempt = 1; $attempt <= 10; ++$attempt) {
            $this->requestReset(\sprintf('jean%d@exemple.fr', $attempt));
            self::assertResponseStatusCodeSame(202);
        }

        $this->requestReset('jean11@exemple.fr');

        $this->assertProblem(429, 'too_many_requests');
    }

    public function test_after_a_reset_the_old_password_is_refused_and_the_new_one_logs_in(): void
    {
        $this->registerAndConfirm('jean@exemple.fr');
        $this->requestReset('jean@exemple.fr');
        $token = $this->resetToken();

        $this->postJson('/api/auth/password-reset/confirm', ['token' => $token, 'password' => self::NEW_PASSWORD]);
        self::assertResponseStatusCodeSame(204);

        $this->login('jean@exemple.fr', self::PASSWORD);
        $this->assertProblem(401, 'invalid_credentials');

        $this->login('jean@exemple.fr', self::NEW_PASSWORD);
        self::assertResponseStatusCodeSame(200);
    }

    public function test_a_session_opened_before_the_reset_ends(): void
    {
        $this->registerAndConfirm('jean@exemple.fr');
        $this->login('jean@exemple.fr');
        self::assertResponseStatusCodeSame(200);
        $this->requestReset('jean@exemple.fr');
        $token = $this->resetToken();

        $this->postJson('/api/auth/password-reset/confirm', ['token' => $token, 'password' => self::NEW_PASSWORD]);
        self::assertResponseStatusCodeSame(204);

        $this->client->request('GET', '/api/me');
        $this->assertProblem(401, 'unauthenticated');
    }

    public function test_a_reset_confirms_a_pending_account_so_it_can_log_in(): void
    {
        $this->register('jean@exemple.fr');
        $this->requestReset('jean@exemple.fr');
        $token = $this->resetToken();

        $this->postJson('/api/auth/password-reset/confirm', ['token' => $token, 'password' => self::NEW_PASSWORD]);
        self::assertResponseStatusCodeSame(204);

        $this->login('jean@exemple.fr', self::NEW_PASSWORD);
        self::assertResponseStatusCodeSame(200);
    }

    public function test_a_token_works_only_once(): void
    {
        $this->registerAndConfirm('jean@exemple.fr');
        $this->requestReset('jean@exemple.fr');
        $token = $this->resetToken();
        $this->postJson('/api/auth/password-reset/confirm', ['token' => $token, 'password' => self::NEW_PASSWORD]);
        self::assertResponseStatusCodeSame(204);

        $this->postJson('/api/auth/password-reset/confirm', ['token' => $token, 'password' => 'encore-un-autre-mdp']);

        $this->assertProblem(400, 'invalid_token');
    }

    public function test_an_unknown_token_is_refused(): void
    {
        $this->postJson('/api/auth/password-reset/confirm', ['token' => 'inconnu', 'password' => self::NEW_PASSWORD]);

        $this->assertProblem(400, 'invalid_token');
    }

    public function test_a_weak_password_is_a_validation_error_and_keeps_the_token(): void
    {
        $this->registerAndConfirm('jean@exemple.fr');
        $this->requestReset('jean@exemple.fr');
        $token = $this->resetToken();

        $this->postJson('/api/auth/password-reset/confirm', ['token' => $token, 'password' => 'court']);
        $this->assertProblem(422, 'validation_failed');
        self::assertSame(['field' => 'password', 'code' => 'invalid_password'], $this->firstViolation());

        $this->postJson('/api/auth/password-reset/confirm', ['token' => $token, 'password' => self::NEW_PASSWORD]);
        self::assertResponseStatusCodeSame(204);
    }

    public function test_the_routes_are_json_only(): void
    {
        $this->client->request('POST', '/api/auth/password-reset/request', content: '{"email":"jean@exemple.fr"}');

        $this->assertProblem(415, 'json_required');
    }
}
