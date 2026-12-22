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
     * @return string the JPEG bytes
     *
     * @throws ImageUnavailable
     */
    public function fetch(string $url): string;

    /**
     * Same checks as fetch(), for a source that serves PNG as well as JPEG.
     *
     * @return string the PNG or JPEG bytes
     *
     * @throws ImageUnavailable
     */
    public function fetchAny(string $url): string;
}
