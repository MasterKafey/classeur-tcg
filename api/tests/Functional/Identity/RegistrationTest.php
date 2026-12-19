<?php

declare(strict_types=1);

namespace App\Tests\Functional\Identity;

use App\Tests\Functional\ApiTestCase;

final class RegistrationTest extends ApiTestCase
{
    public function test_valid_registration_is_accepted_and_queues_a_confirmation_email(): void
    {
        $this->postJson('/api/auth/register', ['email' => 'jean@exemple.fr', 'displayName' => 'Jean', 'password' => self::PASSWORD, 'cardLanguage' => 'en']);

        self::assertResponseStatusCodeSame(202);
        self::assertQueuedEmailCount(1);
    }

    public function test_an_existing_email_gets_the_same_answer_and_an_already_registered_email(): void
    {
        $this->register('jean@exemple.fr');

        $this->postJson('/api/auth/register', ['email' => 'jean@exemple.fr', 'displayName' => 'Autre', 'password' => self::PASSWORD]);

        self::assertResponseStatusCodeSame(202);
        self::assertQueuedEmailCount(1);
        self::assertStringContainsString('déjà', (string) self::getMailerMessage()?->getSubject());
    }

    public function test_a_nine_character_password_is_rejected_with_a_violation(): void
    {
        $this->postJson('/api/auth/register', ['email' => 'jean@exemple.fr', 'displayName' => 'Jean', 'password' => '123456789']);

        $this->assertProblem(422, 'validation_failed');
        self::assertSame(['field' => 'password', 'code' => 'invalid_password'], $this->responseJson()['violations'][0]);
        self::assertQueuedEmailCount(0);
    }

    public function test_each_invalid_field_is_reported_with_its_own_code(): void
    {
        $this->postJson('/api/auth/register', ['email' => 'pas-un-email', 'displayName' => 'Jean', 'password' => self::PASSWORD]);
        self::assertSame(['field' => 'email', 'code' => 'invalid_email'], $this->responseJson()['violations'][0]);

        $this->postJson('/api/auth/register', ['email' => 'jean@exemple.fr', 'displayName' => 'J', 'password' => self::PASSWORD]);
        self::assertSame(['field' => 'displayName', 'code' => 'invalid_display_name'], $this->responseJson()['violations'][0]);

        $this->postJson('/api/auth/register', ['email' => 'jean@exemple.fr', 'displayName' => 'Jean', 'password' => self::PASSWORD, 'cardLanguage' => 'jp']);
        self::assertSame(['field' => 'cardLanguage', 'code' => 'invalid_card_language'], $this->responseJson()['violations'][0]);

        $this->postJson('/api/auth/register', ['email' => ['x'], 'displayName' => 'Jean', 'password' => self::PASSWORD]);
        self::assertSame(['field' => 'email', 'code' => 'invalid_email'], $this->responseJson()['violations'][0]);
    }

    public function test_registration_then_confirmation_link_then_login(): void
    {
        $this->register('jean@exemple.fr');

        $this->postJson('/api/auth/confirm-email', ['token' => $this->confirmationToken()]);
        self::assertResponseStatusCodeSame(204);

        $this->login('jean@exemple.fr');
        self::assertResponseStatusCodeSame(200);
    }

    public function test_a_wrong_confirmation_token_is_rejected(): void
    {
        $this->postJson('/api/auth/confirm-email', ['token' => 'nope']);

        $this->assertProblem(400, 'invalid_token');
    }

    public function test_resend_confirmation_always_answers_accepted(): void
    {
        $this->postJson('/api/auth/resend-confirmation', ['email' => 'inconnu@exemple.fr']);
        self::assertResponseStatusCodeSame(202);
        self::assertQueuedEmailCount(0);

        $this->register('jean@exemple.fr');
        $this->postJson('/api/auth/resend-confirmation', ['email' => 'jean@exemple.fr']);
        self::assertResponseStatusCodeSame(202);
        self::assertQueuedEmailCount(1);
    }

    public function test_resend_confirmation_rejects_a_malformed_email(): void
    {
        $this->postJson('/api/auth/resend-confirmation', ['email' => 'nope']);

        $this->assertProblem(422, 'validation_failed');
        self::assertSame(['field' => 'email', 'code' => 'invalid_email'], $this->responseJson()['violations'][0]);
    }
}
