<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Game\Pokemon;

use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Port\CatalogSource;
use App\Catalog\Domain\Port\GameModule;
use App\Catalog\Domain\Port\GameRules;
use App\Catalog\Domain\Port\PrintingImageSource;
use App\Catalog\Domain\Port\RegionalCodeSource;

final readonly class PokemonModule implements GameModule
{
    public function __construct(
        private PokemonRules $rules,
        private CatalogSource $source,
    ) {
    }

    public function code(): GameCode
    {
        return GameCode::fromString(PokemonRules::GAME);
    }

    public function name(): string
    {
        return 'Pokémon';
    }

    public function rules(): GameRules
    {
        return $this->rules;
    }

    public function source(): CatalogSource
    {
        return $this->source;
    }

    /** The source gives one image per card, and a finish never changes the artwork. */
    public function printingImages(): ?PrintingImageSource
    {
        return null;
    }

    public function regionalCodes(): ?RegionalCodeSource
    {
        return null;
    }
}
