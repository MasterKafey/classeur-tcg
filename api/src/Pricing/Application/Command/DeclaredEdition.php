<?php

declare(strict_types=1);

namespace App\Pricing\Application\Command;

use App\Pricing\Application\Port\PricingModules;

/**
 * The edition given for a set link, checked against the separate editions of the pricing module of the set's game.
 */
final class DeclaredEdition
{
    /**
     * @return string|null the edition lower-cased; null (the main group) when none is given
     *
     * @throws UnknownEdition when the edition is not declared by the module (or the game has no module)
     */
    public static function of(PricingModules $modules, string $game, ?string $edition): ?string
    {
        if (null === $edition) {
            return null;
        }
        $edition = strtolower($edition);
        if (!\in_array($edition, array_map(strtolower(...), $modules->find($game)?->separateEditions() ?? []), true)) {
            throw new UnknownEdition();
        }

        return $edition;
    }
}
