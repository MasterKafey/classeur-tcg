<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Http;

use App\Catalog\Application\Exception\ImageUnavailable;
use App\Catalog\Application\Port\ImageFetcher;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Downloads https:// images through the app HTTP client (User-Agent and per-host delay of the sources).
 * file:// is accepted only inside the fixtures directory, for the placeholder of the fixture source.
 * Whatever comes back must be a JPEG (a PNG too for fetchAny) of reasonable size.
 */
final readonly class HttpImageFetcher implements ImageFetcher
{
    private const JPEG_MAGIC = "\xFF\xD8\xFF";
    private const PNG_MAGIC = "\x89PNG\r\n\x1A\n";
    private const TIMEOUT_SECONDS = 30;

    public function __construct(
        private HttpClientInterface $client,
        private string $fixturesDirectory,
        /** @var positive-int */
        private int $maxBytes = 5_000_000,
    ) {
    }

    #[\Override]
    public function fetch(string $url): string
    {
        $bytes = $this->read($url);
        if (!str_starts_with($bytes, self::JPEG_MAGIC)) {
            throw new ImageUnavailable('not a JPEG');
        }

        return $bytes;
    }

    #[\Override]
    public function fetchAny(string $url): string
    {
        $bytes = $this->read($url);
        if (!str_starts_with($bytes, self::JPEG_MAGIC) && !str_starts_with($bytes, self::PNG_MAGIC)) {
            throw new ImageUnavailable('not a PNG or JPEG');
        }

        return $bytes;
    }

    private function read(string $url): string
    {
        if (str_starts_with($url, 'https://')) {
            $bytes = $this->download($url);
        } elseif (str_starts_with($url, 'file://')) {
            $bytes = $this->readFixture(substr($url, \strlen('file://')));
        } else {
            throw new ImageUnavailable('refused URL scheme');
        }

        if (\strlen($bytes) > $this->maxBytes) {
            throw new ImageUnavailable('image too large');
        }

        return $bytes;
    }

    private function download(string $url): string
    {
        try {
            $response = $this->client->request('GET', $url, [
                'timeout' => self::TIMEOUT_SECONDS,
                'max_duration' => self::TIMEOUT_SECONDS,
                // A redirection could lead to a scheme or a host the URL check above never saw: it is a failure.
                'max_redirects' => 0,
                // Aborts the transfer as soon as it grows beyond the limit.
                'on_progress' => function (int $downloaded): void {
                    if ($downloaded > $this->maxBytes) {
                        throw new ImageUnavailable('image too large');
                    }
                },
            ]);

            return $response->getContent();
        } catch (ExceptionInterface $e) {
            throw new ImageUnavailable($e->getMessage(), previous: $e);
        }
    }

    private function readFixture(string $path): string
    {
        $root = realpath($this->fixturesDirectory);
        $real = realpath($path);
        if (false === $root || false === $real || !str_starts_with($real, $root.\DIRECTORY_SEPARATOR) || !is_file($real)) {
            throw new ImageUnavailable('refused file');
        }

        $bytes = file_get_contents($real, length: $this->maxBytes + 1);
        if (false === $bytes) {
            throw new ImageUnavailable('unreadable file');
        }

        return $bytes;
    }
}
