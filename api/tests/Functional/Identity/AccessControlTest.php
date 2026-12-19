<?php

declare(strict_types=1);

namespace App\Tests\Functional\Identity;

use App\Tests\Functional\ApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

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

        // access_control runs before routing: an anonymous visitor gets 401 whether the route exists or not,
        // so nothing under /api (other than the listed routes) is reachable or even discoverable without a session.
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
