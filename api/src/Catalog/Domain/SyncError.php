<?php

declare(strict_types=1);

namespace App\Catalog\Domain;

enum SyncError: string
{
    case SourceUnavailable = 'source_unavailable';
    case SourceEmpty = 'source_empty';
    case InvalidSourceData = 'invalid_source_data';
}
