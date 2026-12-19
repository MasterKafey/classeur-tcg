<?php

declare(strict_types=1);

namespace App\Tests\Contract\Catalog;

use App\Catalog\Application\Port\ImageStorage;
use App\Catalog\Domain\Exception\InvalidImageKey;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Behaviour every ImageStorage implementation must honour.
 */
trait ImageStorageContract
{
    abstract protected function imageStorage(): ImageStorage;

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidKeys(): iterable
    {
        yield 'traversal' => ['yugioh/../x.jpg'];
        yield 'backslash' => ['yugioh/MAMO/..\\a.jpg'];
        yield 'absolute' => ['/etc/passwd'];
        yield 'lowercase set code' => ['yugioh/mamo/001.jpg'];
        yield 'wrong extension' => ['yugioh/MAMO/001.png'];
        yield 'too deep' => ['yugioh/MAMO/sub/001.jpg'];
        yield 'empty' => [''];
        yield 'game with uppercase' => ['Yugioh/MAMO/001.jpg'];
        yield 'dot file' => ['yugioh/MAMO/.jpg'];
        yield 'trailing newline' => ["yugioh/MAMO/001.jpg\n"];
    }

    #[DataProvider('invalidKeys')]
    public function test_image_storage_rejects_traversal_keys(string $key): void
    {
        $storage = $this->imageStorage();

        foreach ([
            static fn () => $storage->put($key, 'bytes'),
            static fn () => $storage->exists($key),
            static fn () => $storage->absolutePath($key),
        ] as $call) {
            try {
                $call();
                self::fail(\sprintf('The key "%s" should be rejected.', $key));
            } catch (InvalidImageKey) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_image_storage_put_then_exists_and_path_is_inside_root(): void
    {
        $storage = $this->imageStorage();

        self::assertFalse($storage->exists('yugioh/MAMO/001.jpg'));
        self::assertNull($storage->absolutePath('yugioh/MAMO/001.jpg'));

        $storage->put('yugioh/MAMO/001.jpg', 'first');
        $storage->put('yugioh/MAMO/001.jpg', 'second');

        self::assertTrue($storage->exists('yugioh/MAMO/001.jpg'));
        self::assertFalse($storage->exists('yugioh/MAMO/002.jpg'));
        $path = $storage->absolutePath('yugioh/MAMO/001.jpg');
        self::assertNotNull($path);
        self::assertSame('second', file_get_contents($path));
    }
}
