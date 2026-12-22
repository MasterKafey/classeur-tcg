<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pricing\Persistence;

use App\Pricing\Domain\Port\SetMarketLinkRepository;
use App\Tests\Contract\Pricing\SetMarketLinkRepositoryContract;
use App\Tests\Pricing\InMemory\InMemorySetMarketLinkRepository;
use PHPUnit\Framework\TestCase;

final class InMemorySetMarketLinkRepositoryTest extends TestCase
{
    use SetMarketLinkRepositoryContract;

    protected function links(): SetMarketLinkRepository
    {
        return new InMemorySetMarketLinkRepository();
    }
}
