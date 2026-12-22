<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Game\YuGiOh;

use App\Catalog\Domain\Port\PrintingImageSource;
use App\Catalog\Infrastructure\Game\YuGiOh\YuGiOhPrintingImageSourceSelector;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

final class YuGiOhPrintingImageSourceSelectorTest extends TestCase
{
    private function selector(PrintingImageSource $ygoprodeck, PrintingImageSource $fixture): YuGiOhPrintingImageSourceSelector
    {
        $locator = new class(['ygoprodeck' => $ygoprodeck, 'fixture' => $fixture]) implements ContainerInterface {
            /** @param array<string, PrintingImageSource> $sources */
            public function __construct(private array $sources)
            {
            }

            public function get(string $id): PrintingImageSource
            {
                return $this->sources[$id] ?? throw new \OutOfBoundsException($id);
            }

            public function has(string $id): bool
            {
                return isset($this->sources[$id]);
            }
        };

        return new YuGiOhPrintingImageSourceSelector($locator);
    }

    public function test_yugipedia_goes_with_ygoprodeck_and_the_fixture_with_the_fixture(): void
    {
        $yugipedia = $this->createStub(PrintingImageSource::class);
        $fixture = $this->createStub(PrintingImageSource::class);
        $selector = $this->selector($yugipedia, $fixture);

        self::assertSame($yugipedia, $selector->select('ygoprodeck'));
        self::assertSame($fixture, $selector->select('fixture'));
    }

    public function test_rejects_an_unknown_source(): void
    {
        $selector = $this->selector($this->createStub(PrintingImageSource::class), $this->createStub(PrintingImageSource::class));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('CATALOG_SOURCE');
        $selector->select('pokemon');
    }
}
