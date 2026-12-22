<?php

declare(strict_types=1);

namespace App\Catalog\Domain;

/**
 * The file name (without extension) of a card image: the collector number itself when it is a plain one,
 * a short hash of it otherwise (symbols, letters, more than 10 characters), so that every number gets a name
 * matching the image key and the images route.
 */
final class ImageFileName
{
    private const PLAIN = '/\A[A-Za-z0-9-]{1,10}\z/';

    private function __construct()
    {
    }

    public static function forNumber(string $number): string
    {
        if (1 === preg_match(self::PLAIN, $number)) {
            return $number;
        }

        return 'h-'.substr(hash('sha256', $number), 0, 8);
    }
}
