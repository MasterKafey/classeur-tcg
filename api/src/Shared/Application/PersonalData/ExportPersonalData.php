<?php

declare(strict_types=1);

namespace App\Shared\Application\PersonalData;

final readonly class ExportPersonalData
{
    public function __construct(public string $userId)
    {
    }
}
