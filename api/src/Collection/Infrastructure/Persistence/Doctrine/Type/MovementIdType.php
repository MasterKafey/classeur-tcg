<?php

declare(strict_types=1);

namespace App\Collection\Infrastructure\Persistence\Doctrine\Type;

use App\Collection\Domain\MovementId;
use App\Shared\Infrastructure\Persistence\Doctrine\Type\UuidValueObjectType;

final class MovementIdType extends UuidValueObjectType
{
    public const NAME = 'collection_movement_id';

    #[\Override]
    protected function valueObjectClass(): string
    {
        return MovementId::class;
    }

    #[\Override]
    protected function toDatabase(object $value): string
    {
        \assert($value instanceof MovementId);

        return $value->toString();
    }

    #[\Override]
    protected function toPhp(string $value): object
    {
        return MovementId::fromString($value);
    }
}
