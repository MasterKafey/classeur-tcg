<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Game;

use App\Catalog\Domain\Port\CatalogSource;
use App\Catalog\Domain\Port\PrintingImageSource;
use App\Catalog\Domain\Port\RegionalCodeSource;
use App\Catalog\Infrastructure\Game\Magic\MagicModule;
use App\Catalog\Infrastructure\Game\Magic\MagicRules;
use App\Catalog\Infrastructure\Game\YuGiOh\YuGiOhModule;
use App\Catalog\Infrastructure\Game\YuGiOh\YuGiOhRules;
use PHPUnit\Framework\TestCase;

final class GameModulePrintingImagesTest extends TestCase
{
    public function test_yugioh_has_a_source_of_images_per_printing(): void
    {
        $images = $this->createStub(PrintingImageSource::class);

        $module = new YuGiOhModule(new YuGiOhRules(), $this->createStub(CatalogSource::class), $images, $this->createStub(RegionalCodeSource::class));

        self::assertSame($images, $module->printingImages());
    }

    public function test_magic_has_none(): void
    {
        $module = new MagicModule(new MagicRules(), $this->createStub(CatalogSource::class));

        self::assertNull($module->printingImages());
    }

    public function test_only_yugioh_has_regional_codes(): void
    {
        $regional = $this->createStub(RegionalCodeSource::class);

        self::assertSame($regional, new YuGiOhModule(new YuGiOhRules(), $this->createStub(CatalogSource::class), $this->createStub(PrintingImageSource::class), $regional)->regionalCodes());
        self::assertNull(new MagicModule(new MagicRules(), $this->createStub(CatalogSource::class))->regionalCodes());
    }
}
