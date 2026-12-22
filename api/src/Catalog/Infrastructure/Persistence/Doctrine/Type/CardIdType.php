<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Persistence\Doctrine\Type;

use App\Catalog\Domain\CardId;
use App\Shared\Infrastructure\Persistence\Doctrine\Type\UuidValueObjectType;

final class CardIdType extends UuidValueObjectType
{
    public const NAME = 'catalog_card_id';

    #[\Override]
    protected function valueObjectClass(): string
    {
        return CardId::class;
    }

    #[\Override]
    protected function toDatabase(object $value): string
    {
        \assert($value instanceof CardId);

        return $value->toString();
    }

    #[\Override]
    protected function toPhp(string $value): object
    {
        return CardId::fromString($value);
    }
}
