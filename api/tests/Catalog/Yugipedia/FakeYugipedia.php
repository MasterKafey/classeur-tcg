<?php

declare(strict_types=1);

namespace App\Tests\Catalog\Yugipedia;

use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * A Yugipedia MediaWiki API answering "action=query&prop=revisions" from pages held in memory (the recorded
 * excerpts of tests/Fixtures/yugipedia by default), like the real one: titles normalised (underscores), redirects
 * followed when asked, unknown titles reported missing. Records the titles of each request.
 */
final class FakeYugipedia
{
    /** @var array<string, string> title => wikitext */
    public array $pages = [];

    /** @var array<string, string> title => target */
    public array $redirects = [];

    /** @var list<list<string>> titles asked by each request, in order */
    public array $requests = [];

    /** @var list<array<mixed>> query string of each request, in order */
    public array $queries = [];

    /** @var list<MockResponse> answered instead, in order, before the pages */
    public array $failures = [];

    public static function withFixtures(): self
    {
        $wiki = new self();
        $wiki->pages = self::fixturePages('set-pages.json') + self::fixturePages('set-card-lists.json');

        return $wiki;
    }

    /**
     * A Yugipedia holding the pages and redirects of a recorded answer (such as fixtures/catalog/yugioh/yugipedia-sets.json).
     */
    public static function fromRecording(string $path): self
    {
        $body = json_decode((string) file_get_contents($path), true, 512, \JSON_THROW_ON_ERROR);
        $wiki = new self();
        $wiki->pages = self::pagesOf($body);
        $redirects = \is_array($body) && \is_array($body['query'] ?? null) && \is_array($body['query']['redirects'] ?? null) ? $body['query']['redirects'] : [];
        foreach ($redirects as $redirect) {
            if (\is_array($redirect) && \is_string($redirect['from'] ?? null) && \is_string($redirect['to'] ?? null)) {
                $wiki->redirects[$redirect['from']] = $redirect['to'];
            }
        }

        return $wiki;
    }

    /**
     * The pages of a recorded answer of tests/Fixtures/yugipedia.
     *
     * @return array<string, string> title => wikitext
     */
    public static function fixturePages(string $file): array
    {
        return self::pagesOf(json_decode((string) file_get_contents(__DIR__.'/../../Fixtures/yugipedia/'.$file), true, 512, \JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, string> title => wikitext
     */
    private static function pagesOf(mixed $body): array
    {
        $pages = \is_array($body) && \is_array($body['query'] ?? null) && \is_array($body['query']['pages'] ?? null) ? $body['query']['pages'] : [];

        $wikitexts = [];
        foreach ($pages as $page) {
            $revision = \is_array($page) && \is_array($page['revisions'] ?? null) ? ($page['revisions'][0] ?? null) : null;
            $slot = \is_array($revision) && \is_array($revision['slots'] ?? null) ? ($revision['slots']['main'] ?? null) : null;
            if (\is_array($page) && \is_string($page['title'] ?? null) && \is_array($slot) && \is_string($slot['content'] ?? null)) {
                $wikitexts[$page['title']] = $slot['content'];
            }
        }

        return $wikitexts;
    }

    public function client(): MockHttpClient
    {
        return new MockHttpClient(fn (string $method, string $url): MockResponse => $this->answer($url), 'https://yugipedia.com/');
    }

    private function answer(string $url): MockResponse
    {
        parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);
        $this->queries[] = $query;
        $titles = explode('|', \is_string($query['titles'] ?? null) ? $query['titles'] : '');
        $this->requests[] = $titles;

        $failure = array_shift($this->failures);
        if (null !== $failure) {
            return $failure;
        }

        $normalized = [];
        $redirects = [];
        $pages = [];
        foreach ($titles as $title) {
            $name = str_replace('_', ' ', $title);
            if ($name !== $title) {
                $normalized[] = ['fromencoded' => false, 'from' => $title, 'to' => $name];
            }
            if ('1' === ($query['redirects'] ?? null) && isset($this->redirects[$name])) {
                $redirects[] = ['from' => $name, 'to' => $this->redirects[$name]];
                $name = $this->redirects[$name];
            }
            $pages[$name] = isset($this->pages[$name])
                ? ['pageid' => crc32($name), 'ns' => 0, 'title' => $name, 'revisions' => [['slots' => ['main' => ['content' => $this->pages[$name]]]]]]
                : ['ns' => 0, 'title' => $name, 'missing' => true];
        }

        $body = ['batchcomplete' => true, 'query' => array_filter([
            'normalized' => $normalized,
            'redirects' => $redirects,
            'pages' => array_values($pages),
        ], static fn (array $part): bool => [] !== $part)];

        return new MockResponse(json_encode($body, \JSON_THROW_ON_ERROR));
    }
}
