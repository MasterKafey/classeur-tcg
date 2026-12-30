<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Game\YuGiOh;

use App\Catalog\Domain\Port\OnDemandSetSource;
use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;

/**
 * Picks the Yugipedia the sets added on demand come from, with CATALOG_SOURCE: the wiki with "ygoprodeck" (default),
 * the recorded pages with "fixture" (CI e2e, demo, tests: no network). The locator is lazy: only the chosen one is built.
 */
final readonly class YugipediaSetSourceSelector
{
    public function __construct(
        #[AutowireLocator(['ygoprodeck' => new Autowire(service: 'app.catalog.yugipedia_sets.live'), 'fixture' => new Autowire(service: 'app.catalog.yugipedia_sets.fixture')])]
        private ContainerInterface $sources,
    ) {
    }

    public function select(string $name): OnDemandSetSource
    {
        if (!$this->sources->has($name)) {
            throw new \InvalidArgumentException(\sprintf('Unknown CATALOG_SOURCE "%s": expected "ygoprodeck" or "fixture".', $name));
        }

        $source = $this->sources->get($name);
        \assert($source instanceof OnDemandSetSource);

        return $source;
    }
}
