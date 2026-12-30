<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Game;

use App\Catalog\Domain\Exception\GameNotFound;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Port\CatalogSource;
use App\Catalog\Domain\Port\GameModule;
use App\Catalog\Domain\Port\GameRules;
use App\Catalog\Domain\Port\PrintingImageSource;
use App\Catalog\Domain\Port\RegionalCodeSource;
use App\Catalog\Infrastructure\Game\TaggedGameRegistry;
use PHPUnit\Framework\TestCase;

final class TaggedGameRegistryTest extends TestCase
{
    private function module(string $code): GameModule
    {
        $rules = $this->createStub(GameRules::class);
        $source = $this->createStub(CatalogSource::class);

        return new readonly class(GameCode::fromString($code), $rules, $source) implements GameModule {
            public function __construct(private GameCode $code, private GameRules $rules, private CatalogSource $source)
            {
            }

            public function code(): GameCode
            {
                return $this->code;
            }

            public function name(): string
            {
                return $this->code->toString();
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
                return null;
            }

            public function regionalCodes(): ?RegionalCodeSource
            {
                return null;
            }
        };
    }

    public function test_registry_returns_declared_modules_and_rejects_unknown_game(): void
    {
        $a = $this->module('yugioh');
        $b = $this->module('magic');
        $registry = new TaggedGameRegistry(new \ArrayIterator([$a, $b]));

        self::assertSame([$a, $b], $registry->all());
        self::assertSame($b, $registry->get(GameCode::fromString('magic')));

        $this->expectException(GameNotFound::class);
        $registry->get(GameCode::fromString('pokemon'));
    }
}
