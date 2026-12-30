<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Infrastructure\Image;

use App\Catalog\Application\Exception\ImageUnavailable;
use App\Catalog\Infrastructure\Image\GdImageConverter;
use PHPUnit\Framework\Attributes\RequiresFunction;
use PHPUnit\Framework\TestCase;

final class GdImageConverterTest extends TestCase
{
    public function test_a_wide_png_becomes_a_jpeg_of_the_maximum_width(): void
    {
        $jpeg = (new GdImageConverter())->toJpeg(self::png(800, 1168), 420);

        self::assertStringStartsWith("\xFF\xD8\xFF", $jpeg);
        $size = getimagesizefromstring($jpeg);
        self::assertIsArray($size);
        self::assertSame(420, $size[0]);
        self::assertSame(613, $size[1], 'the ratio is kept');
        self::assertSame(\IMAGETYPE_JPEG, $size[2]);
    }

    public function test_a_narrow_jpeg_keeps_its_width(): void
    {
        $jpeg = (new GdImageConverter())->toJpeg(self::jpeg(300, 438), 420);

        $size = getimagesizefromstring($jpeg);
        self::assertIsArray($size);
        self::assertSame([300, 438, \IMAGETYPE_JPEG], [$size[0], $size[1], $size[2]]);
    }

    public function test_a_transparent_png_is_flattened_on_white(): void
    {
        $image = imagecreatetruecolor(10, 10);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, (int) imagecolorallocatealpha($image, 0, 0, 0, 127));
        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();

        $decoded = imagecreatefromstring((new GdImageConverter())->toJpeg($png, 420));
        self::assertNotFalse($decoded);
        $rgb = imagecolorat($decoded, 5, 5);
        self::assertGreaterThan(0xF0, ($rgb >> 16) & 0xFF);
    }

    public function test_invalid_bytes_are_refused(): void
    {
        $this->expectException(ImageUnavailable::class);

        (new GdImageConverter())->toJpeg('definitely not an image', 420);
    }

    public function test_a_non_positive_width_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new GdImageConverter())->toJpeg(self::png(10, 10), 0);
    }

    public function test_an_image_that_would_exhaust_the_memory_limit_is_refused_instead_of_killing_the_process(): void
    {
        $png = self::png(2000, 2000);
        $previous = \ini_get('memory_limit');
        ini_set('memory_limit', (string) (memory_get_usage() + 20 * 1024 * 1024));
        try {
            $this->expectException(ImageUnavailable::class);
            $this->expectExceptionMessage('memory');
            (new GdImageConverter())->toJpeg($png, 420);
        } finally {
            ini_set('memory_limit', (string) $previous);
        }
    }

    public function test_an_image_beyond_eight_million_pixels_is_refused(): void
    {
        $this->expectException(ImageUnavailable::class);

        (new GdImageConverter())->toJpeg(self::png(4000, 2001), 420);
    }

    #[RequiresFunction('imagewebp')]
    public function test_a_webp_with_alpha_becomes_a_jpeg_flattened_on_white(): void
    {
        $jpeg = (new GdImageConverter())->toJpeg(self::transparentWebp(1200, 1676), 600);

        $size = getimagesizefromstring($jpeg);
        self::assertIsArray($size);
        self::assertSame([600, 838, \IMAGETYPE_JPEG], [$size[0], $size[1], $size[2]]);
        $decoded = imagecreatefromstring($jpeg);
        self::assertNotFalse($decoded);
        $rgb = imagecolorat($decoded, 0, 0);
        self::assertGreaterThan(0xF0, ($rgb >> 16) & 0xFF);
        self::assertGreaterThan(0xF0, ($rgb >> 8) & 0xFF);
        self::assertGreaterThan(0xF0, $rgb & 0xFF);
    }

    public function test_ensure_jpeg_keeps_a_jpeg_byte_for_byte(): void
    {
        $jpeg = self::jpeg(800, 1168);

        self::assertSame($jpeg, (new GdImageConverter())->ensureJpeg($jpeg, 600));
    }

    #[RequiresFunction('imagewebp')]
    public function test_ensure_jpeg_converts_a_webp(): void
    {
        $jpeg = (new GdImageConverter())->ensureJpeg(self::transparentWebp(1200, 1676), 600);

        self::assertStringStartsWith("\xFF\xD8\xFF", $jpeg);
        $size = getimagesizefromstring($jpeg);
        self::assertIsArray($size);
        self::assertSame(600, $size[0]);
    }

    public function test_ensure_jpeg_refuses_other_bytes(): void
    {
        $this->expectException(ImageUnavailable::class);

        (new GdImageConverter())->ensureJpeg('GIF89a definitely not', 600);
    }

    /** @param int<1, max> $width
     *  @param int<1, max> $height */
    private static function transparentWebp(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, (int) imagecolorallocatealpha($image, 0, 0, 0, 127));
        ob_start();
        imagewebp($image);

        return (string) ob_get_clean();
    }

    /** @param int<1, max> $width
     *  @param int<1, max> $height */
    private static function png(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    /** @param int<1, max> $width
     *  @param int<1, max> $height */
    private static function jpeg(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        ob_start();
        imagejpeg($image);

        return (string) ob_get_clean();
    }
}
