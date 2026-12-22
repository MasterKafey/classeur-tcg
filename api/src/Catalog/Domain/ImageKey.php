<?php

declare(strict_types=1);

namespace App\Catalog\Domain;

use App\Catalog\Domain\Exception\InvalidImageKey;

/**
 * Storage key of a card image: "<game>/<SET CODE>/<file>.jpg", the same shapes as the public API paths.
 */
final readonly class ImageKey
{
    private const PATTERN = '/\A[a-z0-9-]{2,20}\/[A-Z0-9-]{1,12}\/[A-Za-z0-9-]{1,10}\.jpg\z/';

    /**
     * @throws InvalidImageKey
     */
    public static function assertValid(string $key): void
    {
        if (1 !== preg_match(self::PATTERN, $key)) {
            throw new InvalidImageKey();
        }
    }
}
