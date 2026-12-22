<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Persistence\Doctrine\Type;

use App\Identity\Domain\UserId;
use App\Shared\Infrastructure\Persistence\Doctrine\Type\UuidValueObjectType;

final class UserIdType extends UuidValueObjectType
{
    public const NAME = 'identity_user_id';

    #[\Override]
    protected function valueObjectClass(): string
    {
        return UserId::class;
    }

    #[\Override]
    protected function toDatabase(object $value): string
    {
        \assert($value instanceof UserId);

        return $value->toString();
    }

    #[\Override]
    protected function toPhp(string $value): object
    {
        return UserId::fromString($value);
    }
}
