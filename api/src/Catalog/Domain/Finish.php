<?php

declare(strict_types=1);

namespace App\Catalog\Domain;

enum Finish: string
{
    case Normal = 'normal';
    case Foil = 'foil';
    case Etched = 'etched';
    case Holo = 'holo';
    case Reverse = 'reverse';
    case Pokeball = 'pokeball';
    case Masterball = 'masterball';
    case Cosmos = 'cosmos';
    case Beta = 'beta';
}
