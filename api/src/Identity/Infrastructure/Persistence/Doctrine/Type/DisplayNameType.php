<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Persistence\Doctrine\Type;

use App\Identity\Domain\DisplayName;

final class DisplayNameType extends StringValueObjectType
{
    public const NAME = 'identity_display_name';

    #[\Override]
    protected function valueObjectClass(): string
    {
        return DisplayName::class;
    }

    #[\Override]
    protected function toDatabase(object $value): string
    {
        \assert($value instanceof DisplayName);

        return $value->toString();
    }

    #[\Override]
    protected function toPhp(string $value): object
    {
        return DisplayName::fromString($value);
    }
}
