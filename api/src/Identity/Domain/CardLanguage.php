<?php

declare(strict_types=1);

namespace App\Identity\Domain;

use App\Identity\Domain\Exception\InvalidCardLanguage;

enum CardLanguage: string
{
    case French = 'fr';
    case English = 'en';
    case German = 'de';
    case Italian = 'it';
    case Spanish = 'es';
    case Portuguese = 'pt';

    public static function fromString(string $value): self
    {
        return self::tryFrom($value) ?? throw new InvalidCardLanguage();
    }
}
