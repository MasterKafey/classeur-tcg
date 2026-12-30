<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Game\Cyberpunk;

use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Port\CatalogSource;
use App\Catalog\Domain\Port\GameModule;
use App\Catalog\Domain\Port\GameRules;
use App\Catalog\Domain\Port\PrintingImageSource;
use App\Catalog\Domain\Port\RegionalCodeSource;

final readonly class CyberpunkModule implements GameModule
{
    public function __construct(
        private CyberpunkRules $rules,
        private CatalogSource $source,
    ) {
    }

    public function code(): GameCode
    {
        return GameCode::fromString(CyberpunkRules::GAME);
    }

    public function name(): string
    {
        return 'Cyberpunk TCG';
    }

    public function rules(): GameRules
    {
        return $this->rules;
    }

    public function source(): CatalogSource
    {
        return $this->source;
    }

    /** Each version of a card is a card of its own when its artwork differs: one image per card is enough. */
    public function printingImages(): ?PrintingImageSource
    {
        return null;
    }

    public function regionalCodes(): ?RegionalCodeSource
    {
        return null;
    }
}
