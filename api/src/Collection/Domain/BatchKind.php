<?php

declare(strict_types=1);

namespace App\Collection\Domain;

enum BatchKind: string
{
    case QuickEntry = 'quick_entry';
    case Adjustment = 'adjustment';
    case Undo = 'undo';
    case Import = 'import';
}
