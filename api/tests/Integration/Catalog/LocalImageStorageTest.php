<?php

declare(strict_types=1);

namespace App\Tests\Integration\Catalog;

use App\Catalog\Application\Port\ImageStorage;
use App\Catalog\Infrastructure\Storage\LocalImageStorage;
use App\Tests\Contract\Catalog\ImageStorageContract;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class LocalImageStorageTest extends TestCase
{
    use ImageStorageContract;

    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/classeur-images-'.bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->root);
    }

    protected function imageStorage(): ImageStorage
    {
        return new LocalImageStorage($this->root);
    }

    public function test_the_root_is_created_on_demand_and_put_leaves_no_temporary_file(): void
    {
        self::assertDirectoryDoesNotExist($this->root);

        $this->imageStorage()->put('yugioh/MAMO/001.jpg', 'bytes');

        self::assertSame(['001.jpg'], array_values(array_diff(scandir($this->root.'/yugioh/MAMO') ?: [], ['.', '..'])));
        $path = $this->imageStorage()->absolutePath('yugioh/MAMO/001.jpg');
        self::assertNotNull($path);
        self::assertStringStartsWith((string) realpath($this->root).\DIRECTORY_SEPARATOR, $path);
    }

    public function test_a_symlink_leaving_the_root_is_not_served(): void
    {
        $outside = sys_get_temp_dir().'/classeur-outside-'.bin2hex(random_bytes(6));
        mkdir($outside);
        file_put_contents($outside.'/001.jpg', 'secret');
        mkdir($this->root.'/yugioh', 0o777, true);

        try {
            if (!@symlink($outside, $this->root.'/yugioh/MAMO')) {
                self::markTestSkipped('Symbolic links are not available.');
            }

            self::assertNull($this->imageStorage()->absolutePath('yugioh/MAMO/001.jpg'));
            self::assertFalse($this->imageStorage()->exists('yugioh/MAMO/001.jpg'));
        } finally {
            (new Filesystem())->remove($outside);
        }
    }
}
