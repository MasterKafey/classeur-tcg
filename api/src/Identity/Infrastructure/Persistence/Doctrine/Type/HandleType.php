<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Persistence\Doctrine\Type;

use App\Identity\Domain\Handle;
use App\Shared\Infrastructure\Persistence\Doctrine\Type\StringValueObjectType;

final class HandleType extends StringValueObjectType
{
    public const NAME = 'identity_handle';

    #[\Override]
    protected function valueObjectClass(): string
    {
        return Handle::class;
    }

    #[\Override]
    protected function toDatabase(object $value): string
    {
        \assert($value instanceof Handle);

        return $value->toString();
    }

    #[\Override]
    protected function toPhp(string $value): object
    {
        return Handle::fromStorage($value);
    }
}
