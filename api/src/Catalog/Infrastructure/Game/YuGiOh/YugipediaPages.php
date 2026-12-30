<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Game\YuGiOh;

use App\Catalog\Domain\Exception\CatalogSourceUnavailable;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Reads the wikitext of Yugipedia pages through the MediaWiki API ("action=query&prop=revisions"), fifty titles per
 * request (the API's limit), redirects followed. The client is the configured Yugipedia one (base URI, User-Agent,
 * pace of one request per second, retries). Each title read, found or missing, is kept in the cache for a day: a
 * second run asks nothing again. Not tied to a kind of page: set pages, card lists...
 */
final readonly class YugipediaPages implements YugipediaPageReader
{
    /** The API refuses more titles per request to a client without the bot right. */
    private const BATCH = 50;
    private const TIMEOUT_SECONDS = 30;
    public const CACHE_SECONDS = 86400;
    /** Characters a MediaWiki title cannot hold ("|" also separates the titles of a request). */
    private const ILLEGAL_TITLE = '/[|#<>\[\]{}\x00-\x1f]/u';
    private const MAX_REDIRECTS = 5;
    /** An answer of 50 pages stays far below this; a larger one is refused before it is all read. */
    public const MAX_RESPONSE_BYTES = 16 * 1024 * 1024;

    public function __construct(
        private HttpClientInterface $client,
        private CacheItemPoolInterface $cache,
        private int $maxResponseBytes = self::MAX_RESPONSE_BYTES,
    ) {
    }

    /**
     * @param list<string> $titles
     *
     * @return array<string, YugipediaPage> the pages found, keyed by the title asked, in the order asked
     *
     * @throws CatalogSourceUnavailable when Yugipedia cannot be read
     */
    public function fetch(array $titles): array
    {
        /** @var array<string, YugipediaPage|false> $found title => page, false when missing */
        $found = [];
        $toAsk = [];
        foreach (array_unique($titles) as $title) {
            if ('' === trim($title) || 1 === preg_match(self::ILLEGAL_TITLE, $title)) {
                continue;
            }
            $item = $this->cache->getItem(self::key($title));
            $cached = $item->isHit() ? $item->get() : null;
            if ($cached instanceof YugipediaPage || false === $cached) {
                $found[$title] = $cached;
            } else {
                $toAsk[] = $title;
            }
        }

        foreach (array_chunk($toAsk, self::BATCH) as $batch) {
            foreach ($this->ask($batch) as $title => $page) {
                $found[$title] = $page;
                $item = $this->cache->getItem(self::key($title));
                $this->cache->save($item->set($page)->expiresAfter(self::CACHE_SECONDS));
            }
        }

        $pages = [];
        foreach ($titles as $title) {
            $page = $found[$title] ?? false;
            if (false !== $page) {
                $pages[$title] = $page;
            }
        }

        return $pages;
    }

    /**
     * @param list<string> $titles
     *
     * @return array<string, YugipediaPage|false> every title asked, false when missing
     */
    private function ask(array $titles): array
    {
        $body = $this->get([
            'action' => 'query',
            'prop' => 'revisions',
            'rvprop' => 'content',
            'rvslots' => 'main',
            'redirects' => '1',
            'titles' => implode('|', $titles),
            'format' => 'json',
            'formatversion' => '2',
        ]);

        $query = \is_array($body['query'] ?? null) ? $body['query'] : null;
        $pages = null === $query ? null : ($query['pages'] ?? []);
        if (null === $query || !\is_array($pages)) {
            throw new CatalogSourceUnavailable('unreadable Yugipedia answer');
        }

        $content = [];
        foreach ($pages as $page) {
            if (!\is_array($page) || !\is_string($page['title'] ?? null) || isset($page['missing']) || isset($page['invalid'])) {
                continue;
            }
            $revision = \is_array($page['revisions'] ?? null) ? ($page['revisions'][0] ?? null) : null;
            $slot = \is_array($revision) && \is_array($revision['slots'] ?? null) ? ($revision['slots']['main'] ?? null) : null;
            $wikitext = \is_array($slot) ? ($slot['content'] ?? null) : null;
            if (\is_string($wikitext)) {
                $content[$page['title']] = $wikitext;
            }
        }

        $normalized = self::pairs($query['normalized'] ?? null);
        $redirects = self::pairs($query['redirects'] ?? null);

        $result = [];
        foreach ($titles as $title) {
            $final = $normalized[$title] ?? $title;
            for ($hops = 0; isset($redirects[$final]) && $hops < self::MAX_REDIRECTS; ++$hops) {
                $final = $redirects[$final];
            }
            $result[$title] = isset($content[$final]) ? new YugipediaPage($final, $content[$final]) : false;
        }

        return $result;
    }

    /** @return array<string, string> from => to */
    private static function pairs(mixed $entries): array
    {
        $pairs = [];
        foreach (\is_array($entries) ? $entries : [] as $entry) {
            if (\is_array($entry) && \is_string($entry['from'] ?? null) && \is_string($entry['to'] ?? null)) {
                $pairs[$entry['from']] = $entry['to'];
            }
        }

        return $pairs;
    }

    /**
     * @param array<string, string> $query
     *
     * @return array<mixed>
     */
    private function get(array $query): array
    {
        try {
            $response = $this->client->request('GET', 'api.php', [
                'query' => $query,
                'timeout' => self::TIMEOUT_SECONDS,
                'max_duration' => self::TIMEOUT_SECONDS,
                'max_redirects' => 0,
                // Throwing here cancels the transfer (reported as a transport exception).
                'on_progress' => function (int $downloaded, int $size): void {
                    if ($downloaded > $this->maxResponseBytes || $size > $this->maxResponseBytes) {
                        throw new CatalogSourceUnavailable('Yugipedia answer too large');
                    }
                },
            ]);
            if ($response->getStatusCode() >= 300) {
                throw new CatalogSourceUnavailable(\sprintf('Yugipedia answered HTTP %d', $response->getStatusCode()));
            }
            $content = $response->getContent(false);
        } catch (ExceptionInterface $e) {
            throw new CatalogSourceUnavailable($e->getMessage(), previous: $e);
        }

        try {
            $decoded = json_decode($content, true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new CatalogSourceUnavailable('invalid Yugipedia JSON', previous: $e);
        }
        if (!\is_array($decoded) || isset($decoded['error'])) {
            throw new CatalogSourceUnavailable('unreadable Yugipedia answer');
        }

        return $decoded;
    }

    private static function key(string $title): string
    {
        return 'yugipedia_page.'.hash('xxh128', $title);
    }
}
