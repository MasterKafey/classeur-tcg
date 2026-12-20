<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pricing\Application\EventHandler;

use App\Catalog\Domain\Event\SetContentSynced;
use App\Pricing\Application\Command\RefreshPrices;
use App\Pricing\Application\EventHandler\OnSetContentSyncedRefreshPrices;
use App\Tests\Shared\SpyAsyncCommandBus;
use PHPUnit\Framework\TestCase;

final class OnSetContentSyncedRefreshPricesTest extends TestCase
{
    public function test_a_synchronised_set_queues_the_refresh_of_its_prices(): void
    {
        $bus = new SpyAsyncCommandBus();
        $setId = '0197c4e0-5f3a-7b2c-9d1e-8a4b6c2d1e0f';

        (new OnSetContentSyncedRefreshPrices($bus))(new SetContentSynced($setId, 'yugioh', new \DateTimeImmutable('2026-12-20 10:00:00')));

        self::assertEquals([new RefreshPrices('yugioh', [$setId])], $bus->dispatched);
    }
}
