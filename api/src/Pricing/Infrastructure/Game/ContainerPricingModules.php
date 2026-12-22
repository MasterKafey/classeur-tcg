<?php

declare(strict_types=1);

namespace App\Pricing\Infrastructure\Game;

use App\Pricing\Application\Port\PricingModule;
use App\Pricing\Application\Port\PricingModules;

final readonly class ContainerPricingModules implements PricingModules
{
    /** @param iterable<PricingModule> $modules modules tagged app.pricing_module */
    public function __construct(private iterable $modules)
    {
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
        return array_values([...$this->modules]);
    }
}
