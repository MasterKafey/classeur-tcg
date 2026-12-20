<?php

declare(strict_types=1);

namespace App\Tests\Pricing;

use App\Pricing\Application\Port\PricingModule;
use App\Pricing\Application\Port\PricingModules;
use App\Pricing\Domain\Matching\MappingStrategy;
use App\Pricing\Domain\Matching\NameAndOrderMatcher;

final readonly class FixedPricingModules implements PricingModules
{
    /** @var list<PricingModule> */
    private array $modules;

    public function __construct(PricingModule ...$modules)
    {
        $this->modules = array_values($modules);
    }

    /**
     * A Yu-Gi-Oh-like module (Cardmarket game 3, name-and-order matching), without the infrastructure class.
     */
    public static function yugioh(): self
    {
        return new self(new class implements PricingModule {
            public function code(): string
            {
                return 'yugioh';
            }

            public function cardmarketGameId(): int
            {
                return 3;
            }

            public function mappingStrategy(): MappingStrategy
            {
                return new NameAndOrderMatcher();
            }
        });
    }

    public function find(string $game): ?PricingModule
    {
        foreach ($this->modules as $module) {
            if ($module->code() === $game) {
                return $module;
            }
        }

        return null;
    }

    public function all(): array
    {
        return $this->modules;
    }
}
