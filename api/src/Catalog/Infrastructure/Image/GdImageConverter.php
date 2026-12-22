<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Image;

use App\Catalog\Application\Exception\ImageUnavailable;
use App\Catalog\Application\Port\ImageConverter;

/**
 * Decodes a PNG or JPEG with gd and encodes it again as a JPEG, flattening any transparency on white.
 */
final readonly class GdImageConverter implements ImageConverter
{
    private const QUALITY = 85;
    /** Refuses decompression bombs: a source image above this many pixels is not decoded. */
    private const MAX_PIXELS = 25_000_000;

    #[\Override]
    public function toJpeg(string $bytes, int $maxWidth): string
    {
        if ($maxWidth < 1) {
            throw new \InvalidArgumentException('The maximum width must be positive.');
        }

        $info = @getimagesizefromstring($bytes);
        if (false === $info || !\in_array($info[2], [\IMAGETYPE_PNG, \IMAGETYPE_JPEG], true) || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > self::MAX_PIXELS) {
            throw new ImageUnavailable('not a readable PNG or JPEG');
        }
        $source = @imagecreatefromstring($bytes);
        if (false === $source) {
            throw new ImageUnavailable('image could not be decoded');
        }

        [$width, $height] = [$info[0], $info[1]];
        if ($width > $maxWidth) {
            $height = max(1, (int) round($height * $maxWidth / $width));
            $width = $maxWidth;
        }

        $canvas = imagecreatetruecolor($width, $height);
        $white = imagecolorallocate($canvas, 255, 255, 255);
        if (false === $white) {
            throw new ImageUnavailable('image could not be resized');
        }
        imagefill($canvas, 0, 0, $white);
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $width, $height, $info[0], $info[1]);

        ob_start();
        $encoded = imagejpeg($canvas, null, self::QUALITY);
        $jpeg = (string) ob_get_clean();
        if (!$encoded || '' === $jpeg) {
            throw new ImageUnavailable('image could not be encoded');
        }

        return $jpeg;
    }
}
