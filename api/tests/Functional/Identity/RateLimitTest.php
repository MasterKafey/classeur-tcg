<?php

declare(strict_types=1);

namespace App\Tests\Functional\Identity;

use App\Tests\Functional\ApiTestCase;

final class RateLimitTest extends ApiTestCase
{
    public function test_the_sixth_failed_login_in_fifteen_minutes_is_throttled(): void
    {
        for ($attempt = 1; $attempt <= 5; ++$attempt) {
            $this->login('jean@exemple.fr', 'mauvais-mot-de-passe');
            $this->assertProblem(401, 'invalid_credentials');
        }

        $this->login('jean@exemple.fr', 'mauvais-mot-de-passe');

        $this->assertProblem(429, 'too_many_requests');
        // In seconds, from the limiter: at most the 15-minute window.
        $retryAfter = $this->client->getResponse()->headers->get('Retry-After');
        self::assertNotNull($retryAfter);
        self::assertMatchesRegularExpression('/^\d+$/', $retryAfter);
        self::assertGreaterThanOrEqual(1, (int) $retryAfter);
        self::assertLessThanOrEqual(900, (int) $retryAfter);
    }

    public function test_the_sixth_registration_from_one_ip_in_an_hour_is_throttled(): void
    {
        for ($attempt = 1; $attempt <= 5; ++$attempt) {
            $this->register(\sprintf('jean%d@exemple.fr', $attempt));
        }

        $this->postJson('/api/auth/register', ['email' => 'jean6@exemple.fr', 'displayName' => 'Jean', 'password' => self::PASSWORD]);

        $this->assertProblem(429, 'too_many_requests');
    }

    public function test_registration_is_limited_per_email_across_ips(): void
    {
        for ($attempt = 1; $attempt <= 3; ++$attempt) {
            $this->client->setServerParameter('REMOTE_ADDR', \sprintf('203.0.113.%d', $attempt));
            $this->register('jean@exemple.fr');
        }

        // Another IP, the same address written differently: still the same budget.
        $this->client->setServerParameter('REMOTE_ADDR', '203.0.113.50');
        $this->postJson('/api/auth/register', ['email' => '  Jean@Exemple.FR ', 'displayName' => 'Jean', 'password' => self::PASSWORD]);

        $this->assertProblem(429, 'too_many_requests');
    }

    public function test_exhausting_registration_for_one_email_does_not_block_another(): void
    {
        for ($attempt = 1; $attempt <= 3; ++$attempt) {
            $this->register('jean@exemple.fr');
        }

        $this->register('autre@exemple.fr');
    }

    public function test_resend_confirmation_is_limited_per_email(): void
    {
        for ($attempt = 1; $attempt <= 3; ++$attempt) {
            $this->postJson('/api/auth/resend-confirmation', ['email' => 'jean@exemple.fr']);
            self::assertResponseStatusCodeSame(202);
        }

        $this->postJson('/api/auth/resend-confirmation', ['email' => 'jean@exemple.fr']);

        $this->assertProblem(429, 'too_many_requests');
    }

    public function test_exhausting_resend_confirmation_does_not_block_password_reset(): void
    {
        for ($attempt = 1; $attempt <= 3; ++$attempt) {
            $this->postJson('/api/auth/resend-confirmation', ['email' => 'jean@exemple.fr']);
            self::assertResponseStatusCodeSame(202);
        }
        $this->postJson('/api/auth/resend-confirmation', ['email' => 'jean@exemple.fr']);
        $this->assertProblem(429, 'too_many_requests');

        $this->postJson('/api/auth/password-reset/request', ['email' => 'jean@exemple.fr']);

        self::assertResponseStatusCodeSame(202);
    }

    public function test_exhausting_password_reset_does_not_block_resend_confirmation(): void
    {
        for ($attempt = 1; $attempt <= 3; ++$attempt) {
            $this->postJson('/api/auth/password-reset/request', ['email' => 'jean@exemple.fr']);
            self::assertResponseStatusCodeSame(202);
        }
        $this->postJson('/api/auth/password-reset/request', ['email' => 'jean@exemple.fr']);
        $this->assertProblem(429, 'too_many_requests');

        $this->postJson('/api/auth/resend-confirmation', ['email' => 'jean@exemple.fr']);

        self::assertResponseStatusCodeSame(202);
    }

    public function test_the_ip_budgets_of_resend_confirmation_and_password_reset_are_separate(): void
    {
        for ($attempt = 1; $attempt <= 10; ++$attempt) {
            $this->postJson('/api/auth/resend-confirmation', ['email' => \sprintf('jean%d@exemple.fr', $attempt)]);
            self::assertResponseStatusCodeSame(202);
        }
        $this->postJson('/api/auth/resend-confirmation', ['email' => 'jean11@exemple.fr']);
        $this->assertProblem(429, 'too_many_requests');

        $this->postJson('/api/auth/password-reset/request', ['email' => 'autre@exemple.fr']);

        self::assertResponseStatusCodeSame(202);
    }
}
