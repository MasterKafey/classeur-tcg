<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Game\Cyberpunk;

use App\Catalog\Domain\Port\CatalogSource;
use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;

/**
 * Picks the Cyberpunk TCG source named by CYBERPUNK_CATALOG_SOURCE: "deckodex" (default) or "fixture" (CI e2e,
 * demo). The locator is lazy: only the chosen source is built.
 */
final readonly class CyberpunkSourceSelector
{
    public function __construct(
        #[AutowireLocator(['deckodex' => DeckodexSource::class, 'fixture' => FixtureCyberpunkSource::class])]
        private ContainerInterface $sources,
    ) {
    }

    public function select(string $name): CatalogSource
    {
        if (!$this->sources->has($name)) {
            throw new \InvalidArgumentException(\sprintf('Unknown CYBERPUNK_CATALOG_SOURCE "%s": expected "deckodex" or "fixture".', $name));
        }

        $source = $this->sources->get($name);
        \assert($source instanceof CatalogSource);

        return $source;
    }
}
