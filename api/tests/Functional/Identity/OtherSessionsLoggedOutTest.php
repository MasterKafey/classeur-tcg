<?php

declare(strict_types=1);

namespace App\Tests\Functional\Identity;

use App\Tests\Functional\ApiTestCase;

final class OtherSessionsLoggedOutTest extends ApiTestCase
{
    public function test_changing_the_password_ends_the_other_sessions_but_keeps_the_current_one(): void
    {
        $this->registerAndConfirm('jean@exemple.fr');

        $this->login('jean@exemple.fr');
        $deviceA = $this->sessionCookie();
        $this->client->getCookieJar()->clear();
        $this->login('jean@exemple.fr');
        $deviceB = $this->sessionCookie();
        self::assertNotSame($deviceA->getValue(), $deviceB->getValue());

        $this->useSession($deviceA);
        $this->postJson('/api/me/password', ['currentPassword' => self::PASSWORD, 'newPassword' => 'un-autre-mot-de-passe']);
        self::assertResponseStatusCodeSame(204);

        // The device that changed the password stays signed in...
        $this->client->request('GET', '/api/me');
        self::assertResponseStatusCodeSame(200);
        $this->client->request('GET', '/api/me');
        self::assertResponseStatusCodeSame(200);

        // ... the other one is signed out.
        $this->useSession($deviceB);
        $this->client->request('GET', '/api/me');
        $this->assertProblem(401, 'unauthenticated');
    }
}
