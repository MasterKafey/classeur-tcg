<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Game\YuGiOh;

use App\Catalog\Domain\Port\CatalogSource;
use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;

/**
 * Picks the Yu-Gi-Oh! source named by CATALOG_SOURCE: "ygoprodeck" (default) or "fixture" (CI e2e, demo).
 * The locator is lazy: only the chosen source is built.
 */
final readonly class YuGiOhSourceSelector
{
    public function __construct(
        #[AutowireLocator(['ygoprodeck' => YgoProDeckSource::class, 'fixture' => FixtureYuGiOhSource::class])]
        private ContainerInterface $sources,
    ) {
    }

    public function select(string $name): CatalogSource
    {
        if (!$this->sources->has($name)) {
            throw new \InvalidArgumentException(\sprintf('Unknown CATALOG_SOURCE "%s": expected "ygoprodeck" or "fixture".', $name));
        }

        $source = $this->sources->get($name);
        \assert($source instanceof CatalogSource);

        return $source;
    }
}
