<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Persistence\Doctrine\Type;

use App\Identity\Domain\HashedPassword;
use App\Shared\Infrastructure\Persistence\Doctrine\Type\StringValueObjectType;

final class HashedPasswordType extends StringValueObjectType
{
    public const NAME = 'identity_hashed_password';

    #[\Override]
    protected function valueObjectClass(): string
    {
        return HashedPassword::class;
    }

    #[\Override]
    protected function toDatabase(object $value): string
    {
        \assert($value instanceof HashedPassword);

        return $value->toString();
    }

    #[\Override]
    protected function toPhp(string $value): object
    {
        return HashedPassword::fromString($value);
    }
}
