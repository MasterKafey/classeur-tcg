<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mime\Email as MimeEmail;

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

        if ('' === $content) {
            return [];
        }

        $data = json_decode($content, true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        /** @var array<string, mixed> $data */
        return $data;
    }

    /**
     * @return array<mixed>
     */
    protected function firstViolation(): array
    {
        $violations = $this->responseJson()['violations'] ?? null;
        self::assertIsArray($violations);
        self::assertIsArray($violations[0] ?? null);

        return $violations[0];
    }

    protected function lastEmail(int $index = 0): MimeEmail
    {
        $message = self::getMailerMessage($index);
        self::assertInstanceOf(MimeEmail::class, $message);

        return $message;
    }

    protected function register(string $email, string $displayName = 'Jean'): void
    {
        $this->postJson('/api/auth/register', ['email' => $email, 'displayName' => $displayName, 'password' => self::PASSWORD]);
        self::assertResponseStatusCodeSame(202);
    }

    protected function confirmationToken(): string
    {
        self::assertSame(1, preg_match('/token=([A-Za-z0-9_%.-]+)/', (string) $this->lastEmail()->getHtmlBody(), $matches));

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
