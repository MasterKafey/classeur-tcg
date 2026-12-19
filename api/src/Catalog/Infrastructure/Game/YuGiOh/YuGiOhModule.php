<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Game\YuGiOh;

use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Port\CatalogSource;
use App\Catalog\Domain\Port\GameModule;
use App\Catalog\Domain\Port\GameRules;

final readonly class YuGiOhModule implements GameModule
{
    public function __construct(
        private YuGiOhRules $rules,
        private CatalogSource $source,
    ) {
    }

    public function code(): GameCode
    {
        return GameCode::fromString(YuGiOhRules::GAME);
    }

    public function name(): string
    {
        return 'Yu-Gi-Oh!';
    }

    public function rules(): GameRules
    {
        return $this->rules;
    }

    public function source(): CatalogSource
    {
        return $this->source;
    }
}
