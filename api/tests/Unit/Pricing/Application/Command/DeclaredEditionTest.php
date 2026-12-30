<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pricing\Application\Command;

use App\Pricing\Application\Command\DeclaredEdition;
use App\Pricing\Application\Command\UnknownEdition;
use App\Tests\Pricing\FixedPricingModules;
use PHPUnit\Framework\TestCase;

final class DeclaredEditionTest extends TestCase
{
    public function test_no_edition_is_the_main_group(): void
    {
        self::assertNull(DeclaredEdition::of(FixedPricingModules::yugioh(), 'yugioh', null));
    }

    public function test_a_declared_edition_is_lower_cased(): void
    {
        self::assertSame('beta', DeclaredEdition::of(FixedPricingModules::demo(['Beta']), 'demo', 'BETA'));
    }

    public function test_an_edition_the_module_does_not_declare_is_refused(): void
    {
        $this->expectException(UnknownEdition::class);

        DeclaredEdition::of(FixedPricingModules::yugioh(), 'yugioh', 'beta');
    }

    public function test_an_edition_of_a_game_without_module_is_refused(): void
    {
        $this->expectException(UnknownEdition::class);

        DeclaredEdition::of(FixedPricingModules::yugioh(), 'nope', 'beta');
    }
}
