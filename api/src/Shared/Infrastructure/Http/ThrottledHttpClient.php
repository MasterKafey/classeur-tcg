<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http;

use App\Shared\Domain\Clock;
use Symfony\Component\HttpClient\DecoratorTrait;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Keeps at least $minIntervalMicroseconds between two requests sent to the same host (respect of the sources);
 * a host listed in $hostIntervalsMicroseconds (lowercase name => interval) waits its own interval instead.
 * It decorates the transport shared by every HTTP client of the app, so it sees absolute URLs and one
 * delay per host covers all of them (API and images).
 */
final class ThrottledHttpClient implements HttpClientInterface
{
    use DecoratorTrait;

    /** @var array<string, int> host => time of its last request, in microseconds */
    private array $lastRequestAt = [];

    public function __construct(
        HttpClientInterface $client,
        private readonly Clock $clock,
        private readonly Sleeper $sleeper,
        private readonly int $minIntervalMicroseconds = 100_000,
        /** @var array<string, int> */
        private readonly array $hostIntervalsMicroseconds = [],
    ) {
        $this->client = $client;
    }

    /** @param array<string, mixed> $options */
    public function request(string $method, string $url, array $options = []): ResponseInterface
    {
        $host = strtolower((string) parse_url($url, \PHP_URL_HOST));
        $now = (int) $this->clock->now()->format('Uu');
        $last = $this->lastRequestAt[$host] ?? null;
        $interval = $this->hostIntervalsMicroseconds[$host] ?? $this->minIntervalMicroseconds;

        if (null !== $last && $now - $last < $interval) {
            $wait = $interval - ($now - $last);
            $this->sleeper->sleep($wait);
            $now += $wait;
        }
        $this->lastRequestAt[$host] = $now;

        return $this->client->request($method, $url, $options);
    }
}
