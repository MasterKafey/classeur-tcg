<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Game\Magic;

use App\Catalog\Domain\Port\CatalogSource;
use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;

/**
 * Picks the Magic source named by MAGIC_CATALOG_SOURCE: "scryfall" (default) or "fixture" (CI e2e, demo).
 * The locator is lazy: only the chosen source is built.
 */
final readonly class MagicSourceSelector
{
    public function __construct(
        #[AutowireLocator(['scryfall' => ScryfallSource::class, 'fixture' => FixtureMagicSource::class])]
        private ContainerInterface $sources,
    ) {
    }

    public function select(string $name): CatalogSource
    {
        if (!$this->sources->has($name)) {
            throw new \InvalidArgumentException(\sprintf('Unknown MAGIC_CATALOG_SOURCE "%s": expected "scryfall" or "fixture".', $name));
        }

        $source = $this->sources->get($name);
        \assert($source instanceof CatalogSource);

        return $source;
    }
}
