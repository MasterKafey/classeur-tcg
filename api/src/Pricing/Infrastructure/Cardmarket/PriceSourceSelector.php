<?php

declare(strict_types=1);

namespace App\Pricing\Infrastructure\Cardmarket;

use App\Pricing\Application\Port\PriceSource;
use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;

/**
 * Picks the price source named by PRICE_SOURCE: "cardmarket" (default) or "fixture" (tests, CI e2e, demo).
 * The locator is lazy: only the chosen source is built.
 */
final readonly class PriceSourceSelector
{
    public function __construct(
        #[AutowireLocator(['cardmarket' => CardmarketPriceSource::class, 'fixture' => FixtureCardmarketSource::class])]
        private ContainerInterface $sources,
    ) {
    }

    public function select(string $name): PriceSource
    {
        if (!$this->sources->has($name)) {
            throw new \InvalidArgumentException(\sprintf('Unknown PRICE_SOURCE "%s": expected "cardmarket" or "fixture".', $name));
        }

        $source = $this->sources->get($name);
        \assert($source instanceof PriceSource);

        return $source;
    }
}
