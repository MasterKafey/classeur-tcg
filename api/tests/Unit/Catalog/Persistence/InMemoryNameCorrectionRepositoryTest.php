<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Persistence;

use App\Catalog\Domain\Port\NameCorrectionRepository;
use App\Tests\Catalog\InMemory\InMemoryNameCorrectionRepository;
use App\Tests\Contract\Catalog\NameCorrectionRepositoryContract;
use PHPUnit\Framework\TestCase;

final class InMemoryNameCorrectionRepositoryTest extends TestCase
{
    use NameCorrectionRepositoryContract;

    protected function correctionRepository(): NameCorrectionRepository
    {
        return new InMemoryNameCorrectionRepository();
    }
}
