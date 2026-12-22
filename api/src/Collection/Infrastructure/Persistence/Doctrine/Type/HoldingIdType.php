<?php

declare(strict_types=1);

namespace App\Collection\Infrastructure\Persistence\Doctrine\Type;

use App\Collection\Domain\HoldingId;
use App\Shared\Infrastructure\Persistence\Doctrine\Type\UuidValueObjectType;

final class HoldingIdType extends UuidValueObjectType
{
    public const NAME = 'collection_holding_id';

    #[\Override]
    protected function valueObjectClass(): string
    {
        return HoldingId::class;
    }

    #[\Override]
    protected function toDatabase(object $value): string
    {
        \assert($value instanceof HoldingId);

        return $value->toString();
    }

    #[\Override]
    protected function toPhp(string $value): object
    {
        return HoldingId::fromString($value);
    }
}
