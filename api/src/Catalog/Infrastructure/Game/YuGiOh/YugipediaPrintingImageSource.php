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
 * by prefix "<Name>-<SET>-", the best one is chosen for each rarity, then one request asks the URL of the original image of all the chosen files.
 */
final readonly class YugipediaPrintingImageSource implements PrintingImageSource, ExtendedArtConfirmation
{
    private const IMAGE_HOST = 'https://img.yugipedia.com/';
    /** Listing pages of 500 files: far more than any card has, the cap only guards against an endless loop. */
    private const MAX_LISTING_PAGES = 10;
    private const TIMEOUT_SECONDS = 30;
    /** Originals beyond these limits are never downloaded (the fetcher and the converter would refuse them anyway). */
    private const MAX_FILE_BYTES = 15_000_000;
    private const MAX_PIXELS = 8_000_000;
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
        $prefix = self::prefix($englishName);
        if ('' === $prefix) {
            return [];
        }

        $files = $this->filesWithPrefix($prefix.'-'.$setCode.'-');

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

        $fileUrls = $this->imageUrlsOf(array_values(array_unique($chosen)));

        $urls = [];
        foreach ($chosen as $code => $file) {
            if (isset($fileUrls[$file])) {
                $urls[$code] = $fileUrls[$file];
            }
        }

        return $urls;
    }

    /**
     * Confirmed by an English or European Extended Art file of the card in the set
     * ("<Name>-<SET>-EN-UR-1E-EA.png"), the "OP" proxies left out.
     *
     * @throws ImageUnavailable
     */
    public function confirmsExtendedArt(string $setCode, string $englishName): bool
    {
        $prefix = self::prefix($englishName);
        if ('' === $prefix) {
            return false;
        }

        $files = $this->filesWithPrefix($prefix.'-'.$setCode.'-');

        return null !== self::bestFile($files, $prefix, $setCode, RarityCode::fromString('EA'));
    }

    private static function prefix(string $englishName): string
    {
        return (string) preg_replace('/[^A-Za-z0-9]/', '', $englishName);
    }

    /** @return list<string> names of the files whose name starts with the prefix, without the too heavy or too big ones */
    private function filesWithPrefix(string $prefix): array
    {
        $files = [];
        $continue = [];
        for ($page = 0; $page < self::MAX_LISTING_PAGES; ++$page) {
            $body = $this->get([
                'action' => 'query',
                'list' => 'allimages',
                'aiprefix' => $prefix,
                'aiprop' => 'size',
                'ailimit' => '500',
                'format' => 'json',
                ...$continue,
            ]);

            $images = \is_array($body['query'] ?? null) ? ($body['query']['allimages'] ?? null) : null;
            if (!\is_array($images)) {
                throw new ImageUnavailable('unreadable Yugipedia file list');
            }
            foreach ($images as $image) {
                if (!\is_array($image) || !\is_string($image['name'] ?? null)) {
                    continue;
                }
                $size = $image['size'] ?? null;
                $width = $image['width'] ?? null;
                $height = $image['height'] ?? null;
                if (\is_int($size) && $size > self::MAX_FILE_BYTES) {
                    continue;
                }
                if (\is_int($width) && \is_int($height) && $width * $height > self::MAX_PIXELS) {
                    continue;
                }
                $files[] = $image['name'];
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
     * @return array<string, string> file name => image URL on img.yugipedia.com (the file itself: Yugipedia refuses thumbnails to the API)
     */
    private function imageUrlsOf(array $files): array
    {
        $body = $this->get([
            'action' => 'query',
            'titles' => implode('|', array_map(static fn (string $file): string => 'File:'.$file, $files)),
            'prop' => 'imageinfo',
            'iiprop' => 'url',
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

        $urlByTitle = [];
        foreach ($pages as $page) {
            if (!\is_array($page)) {
                continue;
            }
            $info = \is_array($page['imageinfo'] ?? null) ? ($page['imageinfo'][0] ?? null) : null;
            $url = \is_array($info) ? ($info['url'] ?? null) : null;
            if (\is_string($page['title'] ?? null) && \is_string($url) && str_starts_with($url, self::IMAGE_HOST)) {
                $urlByTitle[$page['title']] = $url;
            }
        }

        $fileUrls = [];
        foreach ($files as $file) {
            $title = 'File:'.$file;
            $url = $urlByTitle[$normalized[$title] ?? $title] ?? $urlByTitle[str_replace('_', ' ', $title)] ?? null;
            if (null !== $url) {
                $fileUrls[$file] = $url;
            }
        }

        return $fileUrls;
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
