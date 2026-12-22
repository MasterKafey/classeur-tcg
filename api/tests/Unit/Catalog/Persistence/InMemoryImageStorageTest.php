<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Persistence;

use App\Catalog\Application\Port\ImageStorage;
use App\Tests\Catalog\InMemory\InMemoryImageStorage;
use App\Tests\Contract\Catalog\ImageStorageContract;
use PHPUnit\Framework\TestCase;

final class InMemoryImageStorageTest extends TestCase
{
    use ImageStorageContract;

    private InMemoryImageStorage $storage;

    protected function setUp(): void
    {
        $this->storage = new InMemoryImageStorage();
    }

    protected function imageStorage(): ImageStorage
    {
        return $this->storage;
    }
}
