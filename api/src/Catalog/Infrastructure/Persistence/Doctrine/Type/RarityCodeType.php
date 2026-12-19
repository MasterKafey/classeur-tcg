<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Persistence\Doctrine\Type;

use App\Catalog\Domain\RarityCode;
use App\Shared\Infrastructure\Persistence\Doctrine\Type\StringValueObjectType;

final class RarityCodeType extends StringValueObjectType
{
    public const NAME = 'catalog_rarity_code';

    #[\Override]
    protected function valueObjectClass(): string
    {
        return RarityCode::class;
    }

    #[\Override]
    protected function toDatabase(object $value): string
    {
        \assert($value instanceof RarityCode);

        return $value->toString();
    }

    #[\Override]
    protected function toPhp(string $value): object
    {
        return RarityCode::fromString($value);
    }
}
