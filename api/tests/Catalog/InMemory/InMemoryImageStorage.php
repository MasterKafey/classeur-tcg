<?php

declare(strict_types=1);

namespace App\Tests\Catalog\InMemory;

use App\Catalog\Application\Port\ImageStorage;
use App\Catalog\Domain\ImageKey;

/**
 * Keeps the bytes in memory. absolutePath() writes a temporary file on demand (removed with the storage).
 */
final class InMemoryImageStorage implements ImageStorage
{
    /** @var array<string, string> */
    private array $images = [];

    /** @var list<string> */
    private array $temporaryFiles = [];

    public function __destruct()
    {
        foreach ($this->temporaryFiles as $file) {
            @unlink($file);
        }
    }

    #[\Override]
    public function put(string $key, string $bytes): void
    {
        ImageKey::assertValid($key);
        $this->images[$key] = $bytes;
    }

    #[\Override]
    public function exists(string $key): bool
    {
        ImageKey::assertValid($key);

        return isset($this->images[$key]);
    }

    #[\Override]
    public function absolutePath(string $key): ?string
    {
        ImageKey::assertValid($key);
        if (!isset($this->images[$key])) {
            return null;
        }

        $file = (string) tempnam(sys_get_temp_dir(), 'classeur-image-');
        file_put_contents($file, $this->images[$key]);
        $this->temporaryFiles[] = $file;

        return $file;
    }
}
