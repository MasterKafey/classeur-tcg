<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Persistence\Doctrine\Type;

use App\Catalog\Domain\PrintingId;
use App\Shared\Infrastructure\Persistence\Doctrine\Type\UuidValueObjectType;

final class PrintingIdType extends UuidValueObjectType
{
    public const NAME = 'catalog_printing_id';

    #[\Override]
    protected function valueObjectClass(): string
    {
        return PrintingId::class;
    }

    #[\Override]
    protected function toDatabase(object $value): string
    {
        \assert($value instanceof PrintingId);

        return $value->toString();
    }

    #[\Override]
    protected function toPhp(string $value): object
    {
        return PrintingId::fromString($value);
    }
}
