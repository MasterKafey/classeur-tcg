<?php

declare(strict_types=1);

namespace App\Catalog\Application\Port;

use App\Catalog\Application\Exception\ImageUnavailable;

/**
 * Re-encodes a downloaded image (JPEG, PNG or WebP) as a JPEG.
 */
interface ImageConverter
{
    /**
     * An image wider than $maxWidth is scaled down to it (never enlarged).
     *
     * @return string the JPEG bytes
     *
     * @throws ImageUnavailable when the bytes are not a readable image
     */
    public function toJpeg(string $bytes, int $maxWidth): string;

    /**
     * A JPEG (recognised by its header, not decoded) comes back untouched, however wide it is.
     * A PNG or a WebP goes through toJpeg().
     *
     * @return string the JPEG bytes
     *
     * @throws ImageUnavailable when the bytes are neither a JPEG nor a readable image
     */
    public function ensureJpeg(string $bytes, int $maxWidth): string;
}
