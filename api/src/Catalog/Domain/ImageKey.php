<?php

declare(strict_types=1);

namespace App\Catalog\Domain;

use App\Catalog\Domain\Exception\InvalidImageKey;

/**
 * Storage key of a card image: "<game>/<SET CODE>/<file>.jpg", the same shapes as the public API paths.
 * The file is a card file name (up to 10 characters) or, for a printing, that name plus a rarity suffix (up to 16).
 */
final readonly class ImageKey
{
    private const PATTERN = '/\A[a-z0-9-]{2,20}\/[A-Z0-9-]{1,12}\/[A-Za-z0-9-]{1,16}\.jpg\z/';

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
