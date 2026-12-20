<?php

declare(strict_types=1);

namespace App\Pricing\Domain;

/**
 * Where a mapping comes from. Only heuristic ones are recomputed; manual and exact ones are never touched
 * by a computation.
 */
enum MappingOrigin: string
{
    case Exact = 'exact';
    case Heuristic = 'heuristic';
    case Manual = 'manual';
}
