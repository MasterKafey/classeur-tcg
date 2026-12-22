<?php

declare(strict_types=1);

namespace App\Catalog\Domain;

enum CorrectionStatus: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
}
