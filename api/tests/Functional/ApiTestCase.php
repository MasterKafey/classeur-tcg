<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

abstract class ApiTestCase extends WebTestCase
{
    protected const PASSWORD = 'un-mot-de-passe-solide';

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        // Limiter state lives in a persistent cache: start every test from a clean slate.
        static::getContainer()->get('cache.rate_limiter')->clear();
    }

    /**
     * @param array<string, mixed>|null $body
     *
     * @return array<string, mixed>
     */
    protected function postJson(string $uri, ?array $body = null): array
    {
        $this->client->request('POST', $uri, server: ['CONTENT_TYPE' => 'application/json'], content: json_encode($body ?? new \stdClass(), \JSON_THROW_ON_ERROR));

        return $this->responseJson();
    }

    /**
     * @return array<string, mixed>
     */
    protected function responseJson(): array
    {
        $content = (string) $this->client->getResponse()->getContent();

        return '' === $content ? [] : json_decode($content, true, flags: \JSON_THROW_ON_ERROR);
    }

    protected function register(string $email, string $displayName = 'Jean'): void
    {
        $this->postJson('/api/auth/register', ['email' => $email, 'displayName' => $displayName, 'password' => self::PASSWORD]);
        self::assertResponseStatusCodeSame(202);
    }

    protected function confirmationToken(): string
    {
        $email = self::getMailerMessage();
        self::assertNotNull($email);
        self::assertSame(1, preg_match('/token=([A-Za-z0-9_%.-]+)/', (string) $email->getHtmlBody(), $matches));

        return urldecode($matches[1]);
    }

    protected function registerAndConfirm(string $email): void
    {
        $this->register($email);
        $this->postJson('/api/auth/confirm-email', ['token' => $this->confirmationToken()]);
        self::assertResponseStatusCodeSame(204);
    }

    protected function login(string $email, string $password = self::PASSWORD): void
    {
        $this->postJson('/api/auth/login', ['email' => $email, 'password' => $password]);
    }

    protected function assertProblem(int $status, string $code): void
    {
        self::assertResponseStatusCodeSame($status);
        self::assertResponseHeaderSame('Content-Type', 'application/problem+json');
        $body = $this->responseJson();
        self::assertSame($code, $body['code'] ?? null);
        self::assertSame($status, $body['status'] ?? null);
        self::assertArrayHasKey('type', $body);
        self::assertArrayHasKey('title', $body);
    }
}
