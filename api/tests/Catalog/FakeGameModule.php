<?php

declare(strict_types=1);

namespace App\Tests\Catalog;

use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Port\CatalogSource;
use App\Catalog\Domain\Port\GameModule;
use App\Catalog\Domain\Port\GameRules;
use App\Catalog\Infrastructure\Game\YuGiOh\YuGiOhRules;

/**
 * A game module for the tests: the real Yu-Gi-Oh! rules by default, and a source set by the test.
 */
final readonly class FakeGameModule implements GameModule
{
    public GameRules $rules;

    public CatalogSource $source;

    public function __construct(
        private string $code = 'yugioh',
        private string $name = 'Yu-Gi-Oh!',
        ?GameRules $rules = null,
        ?CatalogSource $source = null,
    ) {
        $this->rules = $rules ?? new YuGiOhRules();
        $this->source = $source ?? new FakeCatalogSource();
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
}
