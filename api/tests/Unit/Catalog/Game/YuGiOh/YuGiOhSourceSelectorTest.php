<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Game\YuGiOh;

use App\Catalog\Domain\Port\CatalogSource;
use App\Catalog\Infrastructure\Game\YuGiOh\YuGiOhSourceSelector;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

final class YuGiOhSourceSelectorTest extends TestCase
{
    private function selector(CatalogSource $ygoprodeck, CatalogSource $fixture): YuGiOhSourceSelector
    {
        $locator = new class(['ygoprodeck' => $ygoprodeck, 'fixture' => $fixture]) implements ContainerInterface {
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

        return new YuGiOhSourceSelector($locator);
    }

    public function test_selects_the_source_named_by_the_environment(): void
    {
        $ygoprodeck = $this->createStub(CatalogSource::class);
        $fixture = $this->createStub(CatalogSource::class);
        $selector = $this->selector($ygoprodeck, $fixture);

        self::assertSame($ygoprodeck, $selector->select('ygoprodeck'));
        self::assertSame($fixture, $selector->select('fixture'));
    }

    public function test_rejects_an_unknown_source(): void
    {
        $selector = $this->selector($this->createStub(CatalogSource::class), $this->createStub(CatalogSource::class));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('CATALOG_SOURCE');
        $selector->select('pokemon');
    }
}
