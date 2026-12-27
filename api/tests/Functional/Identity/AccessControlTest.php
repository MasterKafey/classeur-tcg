<?php

declare(strict_types=1);

namespace App\Tests\Functional\Identity;

use App\Tests\Functional\ApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Yaml\Yaml;

/**
 * Only an explicit list of routes is public: anything else under /api needs a session, including
 * paths under /api/auth/ or look-alikes of the public ones.
 */
final class AccessControlTest extends ApiTestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function unlistedPaths(): iterable
    {
        yield 'unknown auth path (GET)' => ['GET', '/api/auth/anything'];
        yield 'unknown auth path (POST)' => ['POST', '/api/auth/anything'];
        yield 'unknown password-reset path' => ['POST', '/api/auth/password-reset/other'];
        yield 'login look-alike' => ['POST', '/api/auth/login-extra'];
        yield 'health with a suffix' => ['GET', '/api/health/details'];
        yield 'doc look-alike' => ['GET', '/api/doc.json.bak'];
        yield 'swagger ui path' => ['GET', '/api/doc'];
    }

    #[DataProvider('unlistedPaths')]
    public function test_an_unlisted_path_is_not_public(string $method, string $path): void
    {
        $this->client->request($method, $path, server: ['CONTENT_TYPE' => 'application/json']);

        // Symfony resolves the route before the firewall's access control runs, so a path that matches no route
        // answers 404 (not_found) to everybody. The 404 only says nothing is served there: that the path would
        // not be public if a route existed is asserted on the access_control rule itself, below.
        $this->assertProblem(404, 'not_found');
    }

    public function test_an_existing_route_outside_the_public_list_needs_a_session(): void
    {
        $this->client->request('GET', '/api/me');

        $this->assertProblem(401, 'unauthenticated');
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function publicRules(): iterable
    {
        foreach (['register', 'confirm-email', 'resend-confirmation', 'login', 'logout', 'password-reset/request', 'password-reset/confirm'] as $route) {
            yield 'auth/'.$route => ['/api/auth/'.$route, true];
        }
        yield 'health' => ['/api/health', true];
        yield 'doc.json' => ['/api/doc.json', true];
        yield 'unknown auth path' => ['/api/auth/anything', false];
        yield 'password-reset other' => ['/api/auth/password-reset/other', false];
        yield 'login prefix' => ['/api/auth/login-extra', false];
        yield 'login suffix' => ['/api/auth/login/', false];
        yield 'health suffix' => ['/api/health/details', false];
        yield 'doc ui' => ['/api/doc', false];
        yield 'doc look-alike' => ['/api/doc.json.bak', false];
        yield 'doc unescaped dot' => ['/api/docxjson', false];
        yield 'me' => ['/api/me', false];
    }

    #[DataProvider('publicRules')]
    public function test_the_public_access_rule_matches_only_the_listed_routes(string $path, bool $public): void
    {
        /** @var array{security: array{access_control: list<array{path: string, roles: string}>}} $config */
        $config = Yaml::parseFile(__DIR__.'/../../../config/packages/security.yaml');
        $rules = $config['security']['access_control'];
        $rule = $rules[0];
        self::assertSame('PUBLIC_ACCESS', $rule['roles']);

        self::assertSame($public, 1 === preg_match('#'.$rule['path'].'#', $path));
        // Administration is reserved to administrators.
        self::assertSame('ROLE_ADMIN', $rules[1]['roles']);
        self::assertSame(1, preg_match('#'.$rules[1]['path'].'#', '/api/admin/users'));
        self::assertSame(0, preg_match('#'.$rules[1]['path'].'#', '/api/administrator'));
        // Public profiles and card images are open to visitors, nothing else is.
        self::assertSame(['^/api/profiles/', 'PUBLIC_ACCESS'], [$rules[2]['path'], $rules[2]['roles']]);
        self::assertSame(['^/api/catalog/images/', 'PUBLIC_ACCESS'], [$rules[3]['path'], $rules[3]['roles']]);
        // The catch-all rule that follows demands a session for everything else under /api.
        self::assertSame('IS_AUTHENTICATED_FULLY', $rules[4]['roles']);
        self::assertSame('^/api', $rules[4]['path']);
        self::assertCount(5, $rules);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function privateReads(): iterable
    {
        $set = '0197c4e0-5f3a-7b2c-9d1e-8a4b6c2d1e0f';
        yield 'prices of a set' => ['/api/pricing/sets/'.$set.'/prices'];
        yield 'price history' => ['/api/pricing/printings/'.$set.'/history'];
        yield 'collection value' => ['/api/collection/value'];
        yield 'value history' => ['/api/collection/value/history'];
        yield 'batches' => ['/api/collection/batches'];
        yield 'own holdings' => ['/api/collection/sets/'.$set.'/holdings'];
        yield 'catalogue set' => ['/api/catalog/sets/'.$set];
        yield 'own name corrections' => ['/api/me/name-corrections'];
    }

    #[DataProvider('privateReads')]
    public function test_no_price_value_batch_or_correction_route_is_public(string $path): void
    {
        $this->client->request('GET', $path);

        $this->assertProblem(401, 'unauthenticated');
    }

    public function test_the_documentation_json_stays_public(): void
    {
        $this->client->request('GET', '/api/doc.json');

        self::assertResponseStatusCodeSame(200);
    }

    public function test_health_stays_public(): void
    {
        $this->client->request('GET', '/api/health');

        self::assertResponseStatusCodeSame(200);
    }
}
