<?php

declare(strict_types=1);

namespace App\Tests\Functional\Identity;

use App\Tests\Functional\ApiTestCase;

final class CsrfAndErrorsTest extends ApiTestCase
{
    public function test_a_form_post_is_refused_with_json_required(): void
    {
        $this->client->request('POST', '/api/auth/register', ['email' => 'jean@exemple.fr', 'displayName' => 'Jean', 'password' => self::PASSWORD]);

        $this->assertProblem(415, 'json_required');
        self::assertQueuedEmailCount(0);
    }

    public function test_a_post_without_content_type_is_refused(): void
    {
        $this->client->request('POST', '/api/auth/logout');

        $this->assertProblem(415, 'json_required');
    }

    public function test_the_login_endpoint_is_protected_too(): void
    {
        $this->client->request('POST', '/api/auth/login', ['email' => 'jean@exemple.fr', 'password' => self::PASSWORD]);

        $this->assertProblem(415, 'json_required');
    }

    public function test_json_with_a_charset_is_accepted(): void
    {
        $this->client->request('POST', '/api/auth/confirm-email', server: ['CONTENT_TYPE' => 'application/json; charset=utf-8'], content: '{"token":"x"}');

        $this->assertProblem(400, 'invalid_token');
    }

    public function test_invalid_json_is_refused(): void
    {
        $this->client->request('POST', '/api/auth/register', server: ['CONTENT_TYPE' => 'application/json'], content: '{"email":');

        $this->assertProblem(400, 'invalid_json');
    }

    public function test_a_json_scalar_is_refused(): void
    {
        $this->client->request('POST', '/api/auth/register', server: ['CONTENT_TYPE' => 'application/json'], content: '"texte"');

        $this->assertProblem(400, 'invalid_json');
    }

    public function test_invalid_json_on_login_is_a_problem_too(): void
    {
        $this->client->request('POST', '/api/auth/login', server: ['CONTENT_TYPE' => 'application/json'], content: '{');

        $this->assertProblem(400, 'invalid_json');
    }

    public function test_unknown_routes_and_methods_are_problems(): void
    {
        $this->client->request('GET', '/api/nope');
        $this->assertProblem(404, 'not_found');

        $this->client->request('GET', '/api/auth/register');
        $this->assertProblem(405, 'method_not_allowed');

        $this->client->request('GET', '/api/auth/nope');
        $this->assertProblem(404, 'not_found');
    }

    public function test_safe_methods_do_not_need_a_json_content_type(): void
    {
        $this->client->request('GET', '/api/health');

        self::assertResponseStatusCodeSame(200);
    }

    public function test_the_api_documentation_is_exposed(): void
    {
        $this->client->request('GET', '/api/doc.json');

        self::assertResponseStatusCodeSame(200);
        $doc = $this->responseJson();
        $paths = $doc['paths'] ?? null;
        $components = $doc['components'] ?? null;
        self::assertIsArray($paths);
        self::assertIsArray($components);
        foreach (['/api/auth/register', '/api/auth/confirm-email', '/api/auth/resend-confirmation', '/api/auth/login', '/api/auth/logout', '/api/auth/password-reset/request', '/api/auth/password-reset/confirm', '/api/me'] as $path) {
            self::assertArrayHasKey($path, $paths);
        }
        self::assertIsArray($components['schemas'] ?? null);
        foreach (['MeResponse', 'ProblemResponse', 'Violation'] as $schema) {
            self::assertArrayHasKey($schema, $components['schemas']);
        }
    }
}
