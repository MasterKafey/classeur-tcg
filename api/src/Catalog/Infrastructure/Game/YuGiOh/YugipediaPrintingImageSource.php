<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Game\YuGiOh;

use App\Catalog\Application\Exception\ImageUnavailable;
use App\Catalog\Domain\Port\PrintingImageSource;
use App\Catalog\Domain\RarityCode;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Images of the printings from Yugipedia (MediaWiki API at https://yugipedia.com/api.php), through a client whose
 * base URI and User-Agent are configured. Its files are named
 * "<EnglishNameWithoutPunctuation>-<SET>-<REGION>-<RARITY>[-<EDITION>][-EA].<ext>": the files of a card are listed
 * by prefix, the best one is chosen for each rarity, then one request asks the thumbnails of all the chosen files.
 */
final readonly class YugipediaPrintingImageSource implements PrintingImageSource
{
    private const THUMB_WIDTH = 420;
    private const THUMB_HOST = 'https://img.yugipedia.com/';
    /** Listing pages of 500 files: far more than any card has, the cap only guards against an endless loop. */
    private const MAX_LISTING_PAGES = 10;
    private const TIMEOUT_SECONDS = 30;
    /** English first, then European; any other region is never used. */
    private const REGIONS = ['EN' => 0, 'EU' => 1];
    /** 1st Edition, then Unlimited, then Limited, then no edition at all. */
    private const EDITIONS = ['1E' => 0, 'UE' => 1, 'LE' => 2, '' => 3];

    public function __construct(
        private HttpClientInterface $client,
    ) {
    }

    public function imageUrls(string $setCode, string $englishName, array $rarities): array
    {
        $prefix = (string) preg_replace('/[^A-Za-z0-9]/', '', $englishName);
        if ('' === $prefix) {
            return [];
        }

        $files = $this->filesWithPrefix($prefix);

        /** @var array<string, string> $chosen rarity code => file name */
        $chosen = [];
        foreach ($rarities as $rarity) {
            $file = self::bestFile($files, $prefix, $setCode, $rarity);
            if (null !== $file) {
                $chosen[$rarity->toString()] = $file;
            }
        }
        if ([] === $chosen) {
            return [];
        }

        $thumbs = $this->thumbnails(array_values(array_unique($chosen)));

        $urls = [];
        foreach ($chosen as $code => $file) {
            if (isset($thumbs[$file])) {
                $urls[$code] = $thumbs[$file];
            }
        }

        return $urls;
    }

    /** @return list<string> names of the files whose name starts with the prefix */
    private function filesWithPrefix(string $prefix): array
    {
        $files = [];
        $continue = [];
        for ($page = 0; $page < self::MAX_LISTING_PAGES; ++$page) {
            $body = $this->get([
                'action' => 'query',
                'list' => 'allimages',
                'aiprefix' => $prefix,
                'ailimit' => '500',
                'format' => 'json',
                ...$continue,
            ]);

            $images = \is_array($body['query'] ?? null) ? ($body['query']['allimages'] ?? null) : null;
            if (!\is_array($images)) {
                throw new ImageUnavailable('unreadable Yugipedia file list');
            }
            foreach ($images as $image) {
                if (\is_array($image) && \is_string($image['name'] ?? null)) {
                    $files[] = $image['name'];
                }
            }

            $continue = self::continuation($body);
            if ([] === $continue) {
                break;
            }
        }

        return $files;
    }

    /**
     * The best file of a rarity in a set: English before European, then by edition, ignoring the "OP" proxies and
     * the artworks. The Extended Art (EA) is an Ultra Rare with the "-EA" suffix, which every other rarity forbids.
     *
     * @param list<string> $files
     */
    private static function bestFile(array $files, string $prefix, string $setCode, RarityCode $rarity): ?string
    {
        $mapping = YugipediaRarity::forCode($rarity->toString());
        if (null === $mapping) {
            return null;
        }

        $pattern = \sprintf(
            '/\A%s-%s-(EN|EU)-%s(?:-(1E|UE|LE))?(-EA)?\.(?:png|jpg)\z/i',
            preg_quote($prefix, '/'),
            preg_quote($setCode, '/'),
            preg_quote($mapping['rarity'], '/'),
        );

        $best = null;
        $bestRank = null;
        foreach ($files as $file) {
            if (1 === preg_match('/-OP(?:-|\.|\z)/i', $file) || false !== stripos($file, 'artwork')) {
                continue;
            }
            if (1 !== preg_match($pattern, $file, $match, \PREG_UNMATCHED_AS_NULL)) {
                continue;
            }
            if ((null !== $match[3]) !== $mapping['extendedArt']) {
                continue;
            }

            $rank = [self::REGIONS[strtoupper((string) $match[1])], self::EDITIONS[strtoupper($match[2] ?? '')], $file];
            if (null === $bestRank || $rank < $bestRank) {
                $best = $file;
                $bestRank = $rank;
            }
        }

        return $best;
    }

    /**
     * @param list<string> $files
     *
     * @return array<string, string> file name => thumbnail URL on img.yugipedia.com
     */
    private function thumbnails(array $files): array
    {
        $body = $this->get([
            'action' => 'query',
            'titles' => implode('|', array_map(static fn (string $file): string => 'File:'.$file, $files)),
            'prop' => 'imageinfo',
            'iiprop' => 'url',
            'iiurlwidth' => (string) self::THUMB_WIDTH,
            'format' => 'json',
        ]);

        $query = $body['query'] ?? null;
        $pages = \is_array($query) ? ($query['pages'] ?? null) : null;
        if (!\is_array($query) || !\is_array($pages)) {
            throw new ImageUnavailable('unreadable Yugipedia image info');
        }

        // The API answers with its own form of each title (spaces for underscores...): "normalized" maps them back.
        $normalized = [];
        foreach (\is_array($query['normalized'] ?? null) ? $query['normalized'] : [] as $entry) {
            if (\is_array($entry) && \is_string($entry['from'] ?? null) && \is_string($entry['to'] ?? null)) {
                $normalized[$entry['from']] = $entry['to'];
            }
        }

        $thumbByTitle = [];
        foreach ($pages as $page) {
            if (!\is_array($page)) {
                continue;
            }
            $info = \is_array($page['imageinfo'] ?? null) ? ($page['imageinfo'][0] ?? null) : null;
            $thumb = \is_array($info) ? ($info['thumburl'] ?? null) : null;
            if (\is_string($page['title'] ?? null) && \is_string($thumb) && str_starts_with($thumb, self::THUMB_HOST)) {
                $thumbByTitle[$page['title']] = $thumb;
            }
        }

        $thumbs = [];
        foreach ($files as $file) {
            $title = 'File:'.$file;
            $thumb = $thumbByTitle[$normalized[$title] ?? $title] ?? $thumbByTitle[str_replace('_', ' ', $title)] ?? null;
            if (null !== $thumb) {
                $thumbs[$file] = $thumb;
            }
        }

        return $thumbs;
    }

    /**
     * @param array<mixed> $body
     *
     * @return array<string, string> the parameters to send back for the next page; empty on the last page
     */
    private static function continuation(array $body): array
    {
        $continue = $body['continue'] ?? null;
        if (!\is_array($continue) || !\is_string($continue['aicontinue'] ?? null)) {
            return [];
        }

        $parameters = [];
        foreach ($continue as $key => $value) {
            if (\is_string($key) && \is_string($value)) {
                $parameters[$key] = $value;
            }
        }

        return $parameters;
    }

    /**
     * @param array<string, string> $query
     *
     * @return array<mixed>
     *
     * @throws ImageUnavailable
     */
    private function get(array $query): array
    {
        try {
            $response = $this->client->request('GET', 'api.php', [
                'query' => $query,
                'timeout' => self::TIMEOUT_SECONDS,
                'max_duration' => self::TIMEOUT_SECONDS,
                'max_redirects' => 0,
            ]);
            if ($response->getStatusCode() >= 300) {
                throw new ImageUnavailable(\sprintf('Yugipedia answered HTTP %d', $response->getStatusCode()));
            }
            $content = $response->getContent(false);
        } catch (ExceptionInterface $e) {
            throw new ImageUnavailable($e->getMessage(), previous: $e);
        }

        try {
            $decoded = json_decode($content, true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new ImageUnavailable('invalid Yugipedia JSON', previous: $e);
        }
        if (!\is_array($decoded) || isset($decoded['error'])) {
            throw new ImageUnavailable('unreadable Yugipedia answer');
        }

        return $decoded;
    }
}
