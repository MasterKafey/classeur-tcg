<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Game\YuGiOh;

use App\Catalog\Domain\Exception\CatalogSourceUnavailable;

/**
 * Yugipedia pages from a recorded answer of the MediaWiki API (CATALOG_SOURCE=fixture): yugipedia-sets.json, with its
 * redirects (SK2 is Structure Deck: Kaiba Volume 2). Titles are compared with underscores read as spaces. Never
 * touches the network.
 */
final readonly class FixtureYugipediaPages implements YugipediaPageReader
{
    public function __construct(
        private string $directory,
    ) {
    }

    public function fetch(array $titles): array
    {
        [$pages, $redirects] = $this->recording();

        $found = [];
        foreach ($titles as $title) {
            $final = str_replace('_', ' ', trim($title));
            for ($hops = 0; isset($redirects[$final]) && $hops < 5; ++$hops) {
                $final = $redirects[$final];
            }
            if (isset($pages[$final])) {
                $found[$title] = new YugipediaPage($final, $pages[$final]);
            }
        }

        return $found;
    }

    /**
     * @return array{array<string, string>, array<string, string>} wikitext by title, target by redirected title
     */
    private function recording(): array
    {
        $content = @file_get_contents($this->directory.'/yugipedia-sets.json');
        if (false === $content) {
            throw new CatalogSourceUnavailable('unreadable fixture');
        }
        try {
            $body = json_decode($content, true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new CatalogSourceUnavailable('invalid fixture', previous: $e);
        }
        $query = \is_array($body) && \is_array($body['query'] ?? null) ? $body['query'] : [];

        $pages = [];
        foreach (\is_array($query['pages'] ?? null) ? $query['pages'] : [] as $page) {
            $revision = \is_array($page) && \is_array($page['revisions'] ?? null) ? ($page['revisions'][0] ?? null) : null;
            $slot = \is_array($revision) && \is_array($revision['slots'] ?? null) ? ($revision['slots']['main'] ?? null) : null;
            if (\is_array($page) && \is_string($page['title'] ?? null) && \is_array($slot) && \is_string($slot['content'] ?? null)) {
                $pages[$page['title']] = $slot['content'];
            }
        }
        $redirects = [];
        foreach (\is_array($query['redirects'] ?? null) ? $query['redirects'] : [] as $redirect) {
            if (\is_array($redirect) && \is_string($redirect['from'] ?? null) && \is_string($redirect['to'] ?? null)) {
                $redirects[$redirect['from']] = $redirect['to'];
            }
        }

        return [$pages, $redirects];
    }
}
