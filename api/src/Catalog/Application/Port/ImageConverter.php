<?php

declare(strict_types=1);

namespace App\Catalog\Application\Port;

use App\Catalog\Application\Exception\ImageUnavailable;

/**
 * Re-encodes a downloaded image (PNG or JPEG) as a JPEG.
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
}
