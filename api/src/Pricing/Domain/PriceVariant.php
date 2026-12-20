<?php

declare(strict_types=1);

namespace App\Pricing\Domain;

/**
 * Which fields of a Cardmarket price guide entry price a printing: the normal ones, or the "-foil" ones.
 * Always normal for Yu-Gi-Oh, whose rarities are separate products.
 */
enum PriceVariant: string
{
    case Normal = 'normal';
    case Foil = 'foil';
}
