<?php

declare(strict_types=1);

namespace App\Catalog\Application\Port;

use App\Catalog\Application\Exception\ImageUnavailable;

/**
 * Downloads the bytes of a card image given by a game's source.
 */
interface ImageFetcher
{
    /**
     * @return string the JPEG, PNG or WebP bytes
     *
     * @throws ImageUnavailable
     */
    public function fetch(string $url): string;

    /**
     * Same checks as fetch(), with a larger size cap for the originals of the printings.
     *
     * @return string the JPEG, PNG or WebP bytes
     *
     * @throws ImageUnavailable
     */
    public function fetchAny(string $url): string;
}
