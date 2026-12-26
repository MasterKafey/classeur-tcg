<?php

declare(strict_types=1);

namespace App\Pricing\Domain;

/**
 * Which fields of a Cardmarket price guide entry price a printing: the normal ones, or the shiny ones
 * ("-foil", or "-holo" when the guide names them so). Always normal for Yu-Gi-Oh, whose rarities are separate
 * products. For Magic, one product holds both finishes: normal for the non-foil printing, foil for the foil and
 * etched ones. See ExactMatcher for the general rule.
 */
enum PriceVariant: string
{
    case Normal = 'normal';
    case Foil = 'foil';
}
