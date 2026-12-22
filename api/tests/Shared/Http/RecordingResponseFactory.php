<?php

declare(strict_types=1);

namespace App\Tests\Shared\Http;

use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Transport of every HTTP client in the test environment: no test ever reaches the network.
 * A test queues the responses it expects and reads back the requests that were sent.
 */
final class RecordingResponseFactory
{
    /** @var list<MockResponse> */
    private array $queue = [];

    /** @var list<array{method: string, url: string, headers: list<string>}> */
    private array $requests = [];

    public function queue(MockResponse ...$responses): void
    {
        array_push($this->queue, ...$responses);
    }

    /** @return list<array{method: string, url: string, headers: list<string>}> */
    public function requests(): array
    {
        return $this->requests;
    }

    /** @param array<string, mixed> $options */
    public function __invoke(string $method, string $url, array $options): ResponseInterface
    {
        $headers = $options['headers'] ?? [];
        $this->requests[] = [
            'method' => $method,
            'url' => $url,
            'headers' => array_values(array_filter(\is_array($headers) ? $headers : [], 'is_string')),
        ];

        $response = array_shift($this->queue);
        if (null === $response) {
            throw new \LogicException(\sprintf('Unexpected HTTP request in the test environment: %s %s', $method, $url));
        }

        return $response;
    }
}
