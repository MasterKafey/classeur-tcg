<?php

declare(strict_types=1);

namespace App\Pricing\Domain;

/**
 * Where a mapping comes from. Heuristic and exact ones are derived data, recomputed on every refresh; manual ones are never touched
 * by a computation.
 */
enum MappingOrigin: string
{
    case Exact = 'exact';
    case Heuristic = 'heuristic';
    case Manual = 'manual';
}
