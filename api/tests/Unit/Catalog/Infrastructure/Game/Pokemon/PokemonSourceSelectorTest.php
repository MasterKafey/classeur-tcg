<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Infrastructure\Game\Pokemon;

use App\Catalog\Domain\Port\CatalogSource;
use App\Catalog\Infrastructure\Game\Pokemon\PokemonSourceSelector;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

final class PokemonSourceSelectorTest extends TestCase
{
    private function selector(CatalogSource $fixture): PokemonSourceSelector
    {
        $locator = new class(['fixture' => $fixture]) implements ContainerInterface {
            /** @param array<string, CatalogSource> $sources */
            public function __construct(private array $sources)
            {
            }

            public function get(string $id): CatalogSource
            {
                return $this->sources[$id] ?? throw new \OutOfBoundsException($id);
            }

            public function has(string $id): bool
            {
                return isset($this->sources[$id]);
            }
        };

        return new PokemonSourceSelector($locator);
    }

    public function test_selects_the_source_named_by_the_environment(): void
    {
        $fixture = $this->createStub(CatalogSource::class);

        self::assertSame($fixture, $this->selector($fixture)->select('fixture'));
    }

    public function test_rejects_an_unknown_source(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('POKEMON_CATALOG_SOURCE');
        $this->selector($this->createStub(CatalogSource::class))->select('scryfall');
    }
}
