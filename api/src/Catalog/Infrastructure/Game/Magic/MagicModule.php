<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Game\Magic;

use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Port\CatalogSource;
use App\Catalog\Domain\Port\GameModule;
use App\Catalog\Domain\Port\GameRules;
use App\Catalog\Domain\Port\PrintingImageSource;
use App\Catalog\Domain\Port\RegionalCodeSource;

final readonly class MagicModule implements GameModule
{
    public function __construct(
        private MagicRules $rules,
        private CatalogSource $source,
    ) {
    }

    public function code(): GameCode
    {
        return GameCode::fromString(MagicRules::GAME);
    }

    public function name(): string
    {
        return 'Magic: The Gathering';
    }

    public function rules(): GameRules
    {
        return $this->rules;
    }

    public function source(): CatalogSource
    {
        return $this->source;
    }

    /** Scryfall already gives an image per printing, and a finish never changes the artwork. */
    public function printingImages(): ?PrintingImageSource
    {
        return null;
    }

    public function regionalCodes(): ?RegionalCodeSource
    {
        return null;
    }
}
