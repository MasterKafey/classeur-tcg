<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Game\Pokemon;

use App\Catalog\Domain\Port\CatalogSource;
use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;

/**
 * Picks the Pokémon source named by POKEMON_CATALOG_SOURCE: "tcgdex" (default, declared with the TCGdex source)
 * or "fixture" (CI e2e, demo). The locator is lazy: only the chosen source is built.
 */
final readonly class PokemonSourceSelector
{
    public function __construct(
        #[AutowireLocator(['tcgdex' => TcgdexSource::class, 'fixture' => FixturePokemonSource::class])]
        private ContainerInterface $sources,
    ) {
    }

    public function select(string $name): CatalogSource
    {
        if (!$this->sources->has($name)) {
            throw new \InvalidArgumentException(\sprintf('Unknown POKEMON_CATALOG_SOURCE "%s": expected "tcgdex" or "fixture".', $name));
        }

        $source = $this->sources->get($name);
        \assert($source instanceof CatalogSource);

        return $source;
    }
}
