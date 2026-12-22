<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Game\YuGiOh;

use App\Catalog\Domain\Port\PrintingImageSource;
use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;

/**
 * Picks the source of the images per printing that goes with CATALOG_SOURCE: Yugipedia with "ygoprodeck" (default),
 * the fixture with "fixture" (CI e2e, demo: no network). The locator is lazy: only the chosen source is built.
 */
final readonly class YuGiOhPrintingImageSourceSelector
{
    public function __construct(
        #[AutowireLocator(['ygoprodeck' => YugipediaPrintingImageSource::class, 'fixture' => FixturePrintingImageSource::class])]
        private ContainerInterface $sources,
    ) {
    }

    public function select(string $name): PrintingImageSource
    {
        if (!$this->sources->has($name)) {
            throw new \InvalidArgumentException(\sprintf('Unknown CATALOG_SOURCE "%s": expected "ygoprodeck" or "fixture".', $name));
        }

        $source = $this->sources->get($name);
        \assert($source instanceof PrintingImageSource);

        return $source;
    }
}
