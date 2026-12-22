<?php

declare(strict_types=1);

namespace App\Catalog\Application\Port;

use App\Catalog\Domain\Exception\InvalidImageKey;

/**
 * Where card images are kept. A key is "<game>/<SET CODE>/<file>.jpg" (see ImageKey).
 */
interface ImageStorage
{
    /**
     * Atomic: a reader never sees a partial image.
     *
     * @throws InvalidImageKey
     */
    public function put(string $key, string $bytes): void;

    /**
     * @throws InvalidImageKey
     */
    public function exists(string $key): bool;

    /**
     * @return string|null the real path of the stored file, null when absent
     *
     * @throws InvalidImageKey
     */
    public function absolutePath(string $key): ?string;
}
