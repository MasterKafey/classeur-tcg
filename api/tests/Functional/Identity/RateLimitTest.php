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
    }

    public function test_the_sixth_registration_from_one_ip_in_an_hour_is_throttled(): void
    {
        for ($attempt = 1; $attempt <= 5; ++$attempt) {
            $this->register(\sprintf('jean%d@exemple.fr', $attempt));
        }

        $this->postJson('/api/auth/register', ['email' => 'jean6@exemple.fr', 'displayName' => 'Jean', 'password' => self::PASSWORD]);

        $this->assertProblem(429, 'too_many_requests');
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
}
