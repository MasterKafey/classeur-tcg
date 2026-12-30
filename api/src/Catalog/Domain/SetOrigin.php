<?php

declare(strict_types=1);

namespace App\Catalog\Domain;

/**
 * Where a set comes from: its game's own source (listed every day by the set list), or a source it was added from on
 * demand (Yu-Gi-Oh!: a page of Yugipedia, for the sets the game's source does not know). The set list never creates,
 * updates or deletes a set of another origin, and its content is loaded from the source it came from.
 */
enum SetOrigin: string
{
    case Catalog = 'catalog';
    case Yugipedia = 'yugipedia';
}
