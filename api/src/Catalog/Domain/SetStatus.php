<?php

declare(strict_types=1);

namespace App\Catalog\Domain;

enum SetStatus: string
{
    case Listed = 'listed';
    case Queued = 'queued';
    case Syncing = 'syncing';
    case Ready = 'ready';
    case Failed = 'failed';
}
