<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Game\Magic;

use App\Catalog\Domain\Port\CatalogSource;
use App\Catalog\Infrastructure\Game\Magic\MagicSourceSelector;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

final class MagicSourceSelectorTest extends TestCase
{
    private function selector(CatalogSource $scryfall, CatalogSource $fixture): MagicSourceSelector
    {
        $locator = new class(['scryfall' => $scryfall, 'fixture' => $fixture]) implements ContainerInterface {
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

        return new MagicSourceSelector($locator);
    }

    public function test_selects_the_source_named_by_the_environment(): void
    {
        $scryfall = $this->createStub(CatalogSource::class);
        $fixture = $this->createStub(CatalogSource::class);
        $selector = $this->selector($scryfall, $fixture);

        self::assertSame($scryfall, $selector->select('scryfall'));
        self::assertSame($fixture, $selector->select('fixture'));
    }

    public function test_rejects_an_unknown_source(): void
    {
        $selector = $this->selector($this->createStub(CatalogSource::class), $this->createStub(CatalogSource::class));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('MAGIC_CATALOG_SOURCE');
        $selector->select('ygoprodeck');
    }
}
