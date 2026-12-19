<?php

declare(strict_types=1);

namespace App\Tests\Functional\Identity;

use App\Identity\Domain\Email;
use App\Identity\Domain\Port\UserRepository;
use App\Tests\Functional\ApiTestCase;
use App\Tests\Identity\UserFactory;

final class AdminUsersTest extends ApiTestCase
{
    private function isAdmin(string $email): bool
    {
        $user = static::getContainer()->get(UserRepository::class)->findByEmail(Email::fromString($email));
        self::assertNotNull($user);

        return $user->isAdmin();
    }

    private function idOf(string $email): string
    {
        $user = static::getContainer()->get(UserRepository::class)->findByEmail(Email::fromString($email));
        self::assertNotNull($user);

        return $user->id()->toString();
    }

    public function test_admin_routes_are_closed_to_anonymous_and_to_non_admins(): void
    {
        $this->client->request('GET', '/api/admin/users');
        $this->assertProblem(401, 'unauthenticated');

        $this->postJson('/api/admin/users/0197c4e0-5f3a-7b2c-9d1e-8a4b6c2d1e0f/blocked', ['blocked' => true]);
        $this->assertProblem(401, 'unauthenticated');

        $this->registerAndConfirm('jean@exemple.fr');
        $this->login('jean@exemple.fr');

        $this->client->request('GET', '/api/admin/users');
        $this->assertProblem(403, 'forbidden');

        $this->postJson('/api/admin/users/'.$this->idOf('jean@exemple.fr').'/admin', ['admin' => true]);
        $this->assertProblem(403, 'forbidden');
        self::assertFalse($this->isAdmin('jean@exemple.fr'));
    }

    public function test_the_list_is_paginated_and_searchable_without_secrets(): void
    {
        $this->registerConfirmAndPromote('admin@exemple.fr');
        // Straight into the repository: the registration endpoint is rate limited (5 per hour and per IP).
        $users = static::getContainer()->get(UserRepository::class);
        for ($i = 1; $i <= 21; ++$i) {
            $users->save(UserFactory::active(\sprintf('membre%02d@autre.org', $i)));
        }
        $this->login('admin@exemple.fr');

        $this->client->request('GET', '/api/admin/users');
        self::assertResponseStatusCodeSame(200);
        $page = $this->responseJson();
        self::assertSame(22, $page['total']);
        self::assertSame(1, $page['page']);
        self::assertSame(20, $page['perPage']);
        self::assertIsArray($page['items']);
        self::assertCount(20, $page['items']);

        $this->client->request('GET', '/api/admin/users?page=2');
        $items = $this->responseJson()['items'];
        self::assertIsArray($items);
        self::assertCount(2, $items);

        $this->client->request('GET', '/api/admin/users?q=ADMIN@');
        $found = $this->responseJson();
        self::assertSame(1, $found['total']);
        self::assertIsArray($found['items']);
        $view = $found['items'][0];
        self::assertIsArray($view);
        self::assertSame(['id', 'email', 'displayName', 'roles', 'status', 'createdAt', 'lastLoginAt'], array_keys($view));
        self::assertSame('admin@exemple.fr', $view['email']);
        self::assertSame(['ROLE_USER', 'ROLE_ADMIN'], $view['roles']);
        self::assertSame('active', $view['status']);
        self::assertStringNotContainsString('$argon', (string) $this->client->getResponse()->getContent());
    }

    public function test_an_unusable_page_number_falls_back_to_the_first_page(): void
    {
        $this->registerConfirmAndPromote('admin@exemple.fr');
        $this->login('admin@exemple.fr');

        foreach (['0', '-3', 'abc'] as $page) {
            $this->client->request('GET', '/api/admin/users?page='.$page);
            self::assertResponseStatusCodeSame(200);
            self::assertSame(1, $this->responseJson()['page']);
        }
    }

    public function test_a_huge_page_number_is_clamped_instead_of_failing(): void
    {
        $this->registerConfirmAndPromote('admin@exemple.fr');
        $this->login('admin@exemple.fr');

        $this->client->request('GET', '/api/admin/users?page=99999999999999999999');

        self::assertResponseStatusCodeSame(200);
        $page = $this->responseJson();
        self::assertSame(10000, $page['page']);
        self::assertSame([], $page['items']);
    }

    public function test_the_admin_role_can_be_granted_and_revoked(): void
    {
        $this->registerConfirmAndPromote('admin@exemple.fr');
        $this->registerAndConfirm('jean@exemple.fr');
        $this->login('admin@exemple.fr');
        $jean = $this->idOf('jean@exemple.fr');

        $this->postJson('/api/admin/users/'.$jean.'/admin', ['admin' => true]);
        self::assertResponseStatusCodeSame(204);
        self::assertTrue($this->isAdmin('jean@exemple.fr'));

        $this->postJson('/api/admin/users/'.$jean.'/admin', ['admin' => false]);
        self::assertResponseStatusCodeSame(204);
        self::assertFalse($this->isAdmin('jean@exemple.fr'));
    }

    public function test_a_pending_or_blocked_account_cannot_be_promoted(): void
    {
        $this->registerConfirmAndPromote('admin@exemple.fr');
        $this->register('attente@exemple.fr');
        $this->registerAndConfirm('bloque@exemple.fr');
        $this->login('admin@exemple.fr');
        $this->postJson('/api/admin/users/'.$this->idOf('bloque@exemple.fr').'/blocked', ['blocked' => true]);
        self::assertResponseStatusCodeSame(204);

        foreach (['attente@exemple.fr', 'bloque@exemple.fr'] as $email) {
            $this->postJson('/api/admin/users/'.$this->idOf($email).'/admin', ['admin' => true]);

            $this->assertProblem(409, 'account_not_active');
            self::assertFalse($this->isAdmin($email));
        }
    }

    public function test_the_last_admin_cannot_lose_the_role(): void
    {
        $this->registerConfirmAndPromote('admin@exemple.fr');
        $this->login('admin@exemple.fr');

        $this->postJson('/api/admin/users/'.$this->idOf('admin@exemple.fr').'/admin', ['admin' => false]);

        $this->assertProblem(409, 'last_admin');
        self::assertTrue($this->isAdmin('admin@exemple.fr'));
    }

    public function test_the_body_and_the_target_are_validated(): void
    {
        $this->registerConfirmAndPromote('admin@exemple.fr');
        $this->login('admin@exemple.fr');
        $admin = $this->idOf('admin@exemple.fr');

        $this->postJson('/api/admin/users/'.$admin.'/admin');
        $this->assertProblem(422, 'validation_failed');
        self::assertSame(['field' => 'admin', 'code' => 'invalid_boolean'], $this->firstViolation());

        $this->postJson('/api/admin/users/'.$admin.'/blocked', ['blocked' => 'yes']);
        $this->assertProblem(422, 'validation_failed');
        self::assertSame(['field' => 'blocked', 'code' => 'invalid_boolean'], $this->firstViolation());

        $this->postJson('/api/admin/users/0197c4e0-5f3a-7b2c-9d1e-8a4b6c2d1e0f/blocked', ['blocked' => true]);
        $this->assertProblem(404, 'not_found');

        $this->postJson('/api/admin/users/pas-un-uuid/blocked', ['blocked' => true]);
        $this->assertProblem(404, 'not_found');
    }

    public function test_a_blocked_account_loses_its_sessions_and_cannot_log_in_until_unblocked(): void
    {
        $this->registerConfirmAndPromote('admin@exemple.fr');
        $this->registerAndConfirm('jean@exemple.fr');
        $this->login('jean@exemple.fr');
        $jeanSession = $this->sessionCookie();
        $this->client->getCookieJar()->clear();
        $this->login('admin@exemple.fr');
        $jean = $this->idOf('jean@exemple.fr');

        $this->postJson('/api/admin/users/'.$jean.'/blocked', ['blocked' => true]);
        self::assertResponseStatusCodeSame(204);

        $adminSession = $this->sessionCookie();
        $this->useSession($jeanSession);
        $this->client->request('GET', '/api/me');
        $this->assertProblem(401, 'unauthenticated');
        $this->login('jean@exemple.fr');
        $this->assertProblem(403, 'account_blocked');

        $this->useSession($adminSession);
        $this->postJson('/api/admin/users/'.$jean.'/blocked', ['blocked' => false]);
        self::assertResponseStatusCodeSame(204);
        $this->client->getCookieJar()->clear();
        $this->login('jean@exemple.fr');
        self::assertResponseStatusCodeSame(200);
    }

    public function test_an_admin_cannot_block_themselves(): void
    {
        $this->registerConfirmAndPromote('admin@exemple.fr');
        $this->registerConfirmAndPromote('autre@exemple.fr');
        $this->login('admin@exemple.fr');

        $this->postJson('/api/admin/users/'.$this->idOf('admin@exemple.fr').'/blocked', ['blocked' => true]);

        $this->assertProblem(409, 'cannot_block_self');
        $this->client->request('GET', '/api/me');
        self::assertResponseStatusCodeSame(200);
    }
}
