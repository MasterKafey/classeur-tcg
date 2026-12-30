<?php

declare(strict_types=1);

namespace App\Tests\Catalog;

use App\Catalog\Application\Exception\ImageUnavailable;
use App\Catalog\Application\Port\ImageConverter;

/**
 * "Converts" by prefixing the bytes, except the ones marked as unreadable. ensureJpeg leaves a JPEG header alone.
 */
final class FakeImageConverter implements ImageConverter
{
    /** @var list<string> */
    public array $unreadable = [];

    #[\Override]
    public function toJpeg(string $bytes, int $maxWidth): string
    {
        if (\in_array($bytes, $this->unreadable, true)) {
            throw new ImageUnavailable('unreadable image');
        }

        return 'jpeg'.$maxWidth.':'.$bytes;
    }

    #[\Override]
    public function ensureJpeg(string $bytes, int $maxWidth): string
    {
        return str_starts_with($bytes, "\xFF\xD8\xFF") ? $bytes : $this->toJpeg($bytes, $maxWidth);
    }
}
