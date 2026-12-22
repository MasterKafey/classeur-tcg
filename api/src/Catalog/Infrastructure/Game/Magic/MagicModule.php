<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Game\Magic;

use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Port\CatalogSource;
use App\Catalog\Domain\Port\GameModule;
use App\Catalog\Domain\Port\GameRules;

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
}
