<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Persistence\Doctrine\Type;

use App\Catalog\Domain\SetId;
use App\Shared\Infrastructure\Persistence\Doctrine\Type\UuidValueObjectType;

final class SetIdType extends UuidValueObjectType
{
    public const NAME = 'catalog_set_id';

    #[\Override]
    protected function valueObjectClass(): string
    {
        return SetId::class;
    }

    #[\Override]
    protected function toDatabase(object $value): string
    {
        \assert($value instanceof SetId);

        return $value->toString();
    }

    #[\Override]
    protected function toPhp(string $value): object
    {
        return SetId::fromString($value);
    }
}
