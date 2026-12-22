<?php

declare(strict_types=1);

namespace App\Collection\Infrastructure\Persistence\Doctrine\Type;

use App\Collection\Domain\BatchId;
use App\Shared\Infrastructure\Persistence\Doctrine\Type\UuidValueObjectType;

final class BatchIdType extends UuidValueObjectType
{
    public const NAME = 'collection_batch_id';

    #[\Override]
    protected function valueObjectClass(): string
    {
        return BatchId::class;
    }

    #[\Override]
    protected function toDatabase(object $value): string
    {
        \assert($value instanceof BatchId);

        return $value->toString();
    }

    #[\Override]
    protected function toPhp(string $value): object
    {
        return BatchId::fromString($value);
    }
}
