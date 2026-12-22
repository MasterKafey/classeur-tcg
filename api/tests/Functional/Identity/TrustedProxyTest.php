<?php

declare(strict_types=1);

namespace App\Tests\Functional\Identity;

use App\Tests\Functional\ApiTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Storage\NativeSessionStorageFactory;

/**
 * Behind a TLS reverse proxy (TRUSTED_PROXIES set), the client address and scheme come from X-Forwarded-*:
 * limiters see the real client and the session cookie is Secure. Without the variable, these headers are ignored.
 */
final class TrustedProxyTest extends ApiTestCase
{
    private mixed $serverValue = null;
    private mixed $envValue = null;

    protected function setUp(): void
    {
        $this->serverValue = $_SERVER['TRUSTED_PROXIES'] ?? null;
        $this->envValue = $_ENV['TRUSTED_PROXIES'] ?? null;
        // Read when the kernel boots (each test boots its own).
        $_SERVER['TRUSTED_PROXIES'] = $_ENV['TRUSTED_PROXIES'] = str_contains($this->name(), 'with_trusted_proxies') ? '127.0.0.1/8' : '';

        parent::setUp();
    }

    protected function tearDown(): void
    {
        unset($_SERVER['TRUSTED_PROXIES'], $_ENV['TRUSTED_PROXIES']);
        if (null !== $this->serverValue) {
            $_SERVER['TRUSTED_PROXIES'] = $this->serverValue;
        }
        if (null !== $this->envValue) {
            $_ENV['TRUSTED_PROXIES'] = $this->envValue;
        }
        // The kernel sets the trusted proxies statically: leave the other tests as they found them.
        Request::setTrustedProxies([], 0);

        parent::tearDown();
    }

    public function test_with_trusted_proxies_the_forwarded_client_and_scheme_are_used(): void
    {
        $this->registerAndConfirm('jean@exemple.fr');

        $this->forwardedLogin();

        self::assertResponseStatusCodeSame(200);
        self::assertSame('203.0.113.7', $this->client->getRequest()->getClientIp());
        self::assertTrue($this->client->getRequest()->isSecure());
        self::assertTrue($this->sessionCookieIsSecureOutsideTests());
        // Only the client address and the scheme are trusted: the host and port are never taken from the proxy
        // (e-mail links use APP_WEB_URL), so a client value passed through by the proxy changes nothing.
        self::assertSame('localhost', $this->client->getRequest()->getHost());
        self::assertSame(443, $this->client->getRequest()->getPort());
    }

    public function test_without_trusted_proxies_the_forwarded_headers_are_ignored(): void
    {
        $this->registerAndConfirm('jean@exemple.fr');

        $this->forwardedLogin();

        self::assertResponseStatusCodeSame(200);
        self::assertSame('127.0.0.1', $this->client->getRequest()->getClientIp());
        self::assertFalse($this->client->getRequest()->isSecure());
        self::assertFalse($this->sessionCookieIsSecureOutsideTests());
    }

    /**
     * Whether the session cookie of the login request is Secure with the session storage used outside tests.
     *
     * "cookie_secure: auto" is applied by the native session storage (from Request::isSecure()), which the test
     * environment replaces with a mock storage: build the native storage with the configured options and the request
     * the kernel handled, read the resulting cookie parameters, then restore them.
     */
    private function sessionCookieIsSecureOutsideTests(): bool
    {
        /** @var array<string, mixed> $options */
        $options = static::getContainer()->getParameter('session.storage.options');
        self::assertSame('auto', $options['cookie_secure']);
        $iniSecure = (string) \ini_get('session.cookie_secure');

        try {
            (new NativeSessionStorageFactory($options, null, null, true))->createStorage($this->client->getRequest());

            return session_get_cookie_params()['secure'];
        } finally {
            ini_set('session.cookie_secure', $iniSecure);
        }
    }

    private function forwardedLogin(): void
    {
        $this->client->request('POST', '/api/auth/login', server: [
            'REMOTE_ADDR' => '127.0.0.1',
            'HTTP_X_FORWARDED_FOR' => '203.0.113.7',
            'HTTP_X_FORWARDED_PROTO' => 'https',
            'HTTP_X_FORWARDED_HOST' => 'attacker.example',
            'HTTP_X_FORWARDED_PORT' => '8443',
            'CONTENT_TYPE' => 'application/json',
        ], content: json_encode(['email' => 'jean@exemple.fr', 'password' => self::PASSWORD], \JSON_THROW_ON_ERROR));
    }
}
