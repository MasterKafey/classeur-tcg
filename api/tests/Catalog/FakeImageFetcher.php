<?php

declare(strict_types=1);

namespace App\Tests\Catalog;

use App\Catalog\Application\Exception\ImageUnavailable;
use App\Catalog\Application\Port\ImageFetcher;

/**
 * Answers every URL with fake JPEG bytes derived from the URL, except the ones marked as failing.
 */
final class FakeImageFetcher implements ImageFetcher
{
    /** @var list<string> */
    public array $fetched = [];

    /** @var list<string> */
    public array $failing = [];

    /** @var array<string, string> URL => bytes served instead of bytesFor() */
    public array $bodies = [];

    public function fetch(string $url): string
    {
        $this->fetched[] = $url;
        if (\in_array($url, $this->failing, true)) {
            throw new ImageUnavailable('unreachable: '.$url);
        }

        return $this->bodies[$url] ?? self::bytesFor($url);
    }

    public function fetchAny(string $url): string
    {
        return $this->fetch($url);
    }

    public static function bytesFor(string $url): string
    {
        return "\xFF\xD8\xFF".$url;
    }
}
