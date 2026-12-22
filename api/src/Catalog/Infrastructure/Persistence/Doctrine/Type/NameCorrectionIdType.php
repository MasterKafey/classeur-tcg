<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Persistence\Doctrine\Type;

use App\Catalog\Domain\NameCorrectionId;
use App\Shared\Infrastructure\Persistence\Doctrine\Type\UuidValueObjectType;

final class NameCorrectionIdType extends UuidValueObjectType
{
    public const NAME = 'catalog_name_correction_id';

    #[\Override]
    protected function valueObjectClass(): string
    {
        return NameCorrectionId::class;
    }

    #[\Override]
    protected function toDatabase(object $value): string
    {
        \assert($value instanceof NameCorrectionId);

        return $value->toString();
    }

    #[\Override]
    protected function toPhp(string $value): object
    {
        return NameCorrectionId::fromString($value);
    }
}
