<?php

declare(strict_types=1);

namespace App\Collection\Domain;

use App\Collection\Domain\Exception\InvalidLanguage;

/**
 * Language of the copies a user holds. Same values as Identity's card language, but a copy of its own:
 * Collection does not depend on Identity.
 */
enum Language: string
{
    case French = 'fr';
    case English = 'en';
    case German = 'de';
    case Italian = 'it';
    case Spanish = 'es';
    case Portuguese = 'pt';

    public static function fromString(string $value): self
    {
        return self::tryFrom($value) ?? throw new InvalidLanguage();
    }
}
