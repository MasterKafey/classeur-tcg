<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Storage;

use App\Catalog\Application\Port\ImageStorage;
use App\Catalog\Domain\ImageKey;

/**
 * Images on the local disk, under a root directory (var/storage/images, outside the public directory).
 */
final readonly class LocalImageStorage implements ImageStorage
{
    public function __construct(private string $root)
    {
    }

    #[\Override]
    public function put(string $key, string $bytes): void
    {
        ImageKey::assertValid($key);

        $path = $this->root.'/'.$key;
        $directory = \dirname($path);
        if (!is_dir($directory) && !@mkdir($directory, 0o775, true) && !is_dir($directory)) {
            throw new \RuntimeException(\sprintf('Cannot create the directory "%s".', $directory));
        }

        // Written beside the target then renamed: readers see the old image or the new one, never half of it.
        $temporary = $directory.'/.'.bin2hex(random_bytes(8)).'.tmp';
        if (false === @file_put_contents($temporary, $bytes)) {
            throw new \RuntimeException('Cannot write the image.');
        }
        if (!@rename($temporary, $path)) {
            @unlink($temporary);

            throw new \RuntimeException('Cannot store the image.');
        }
    }

    #[\Override]
    public function exists(string $key): bool
    {
        return null !== $this->absolutePath($key);
    }

    #[\Override]
    public function absolutePath(string $key): ?string
    {
        ImageKey::assertValid($key);

        $root = realpath($this->root);
        $path = realpath($this->root.'/'.$key);
        if (false === $root || false === $path) {
            return null;
        }

        // A symbolic link must not lead out of the root.
        if (!str_starts_with($path, $root.\DIRECTORY_SEPARATOR) || !is_file($path)) {
            return null;
        }

        return $path;
    }
}
