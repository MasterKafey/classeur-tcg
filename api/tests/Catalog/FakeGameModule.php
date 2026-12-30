<?php

declare(strict_types=1);

namespace App\Tests\Catalog;

use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Port\CatalogSource;
use App\Catalog\Domain\Port\GameModule;
use App\Catalog\Domain\Port\GameRules;
use App\Catalog\Domain\Port\PrintingImageSource;
use App\Catalog\Domain\Port\RegionalCodeSource;
use App\Catalog\Infrastructure\Game\YuGiOh\YuGiOhRules;

/**
 * A game module for the tests: the real Yu-Gi-Oh! rules by default, and sources set by the test.
 */
final readonly class FakeGameModule implements GameModule
{
    public GameRules $rules;

    public CatalogSource $source;

    public ?PrintingImageSource $printingImages;

    public ?RegionalCodeSource $regionalCodes;

    public function __construct(
        private string $code = 'yugioh',
        private string $name = 'Yu-Gi-Oh!',
        ?GameRules $rules = null,
        ?CatalogSource $source = null,
        ?PrintingImageSource $printingImages = null,
        ?RegionalCodeSource $regionalCodes = null,
    ) {
        $this->rules = $rules ?? new YuGiOhRules();
        $this->source = $source ?? new FakeCatalogSource();
        $this->printingImages = $printingImages;
        $this->regionalCodes = $regionalCodes;
    }

    public function code(): GameCode
    {
        return GameCode::fromString($this->code);
    }

    public function name(): string
    {
        return $this->name;
    }

    public function rules(): GameRules
    {
        return $this->rules;
    }

    public function source(): CatalogSource
    {
        return $this->source;
    }

    public function printingImages(): ?PrintingImageSource
    {
        return $this->printingImages;
    }

    public function regionalCodes(): ?RegionalCodeSource
    {
        return $this->regionalCodes;
    }
}
