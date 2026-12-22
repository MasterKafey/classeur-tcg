<?php

declare(strict_types=1);

namespace App\Tests\Contract\Pricing;

use App\Pricing\Domain\Port\PricingStateRepository;

/**
 * Behaviour every PricingStateRepository implementation must honour (in-memory and DBAL alike).
 */
trait PricingStateRepositoryContract
{
    abstract protected function state(): PricingStateRepository;

    public function test_the_load_date_is_null_then_kept_per_game(): void
    {
        $repository = $this->state();
        self::assertNull($repository->productsLoadedAt('yugioh'));

        $repository->markProductsLoaded('yugioh', new \DateTimeImmutable('2026-12-19 01:00:00+00:00'));
        $repository->markProductsLoaded('yugioh', new \DateTimeImmutable('2026-12-20 01:43:49+00:00'));

        $loadedAt = $repository->productsLoadedAt('yugioh');
        self::assertNotNull($loadedAt);
        self::assertSame((new \DateTimeImmutable('2026-12-20 01:43:49+00:00'))->getTimestamp(), $loadedAt->getTimestamp());
        self::assertNull($repository->productsLoadedAt('magic'));
    }
}
