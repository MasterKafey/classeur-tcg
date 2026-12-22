<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Persistence\Doctrine\Type;

use App\Identity\Domain\VerificationTokenId;
use App\Shared\Infrastructure\Persistence\Doctrine\Type\UuidValueObjectType;

final class VerificationTokenIdType extends UuidValueObjectType
{
    public const NAME = 'identity_verification_token_id';

    #[\Override]
    protected function valueObjectClass(): string
    {
        return VerificationTokenId::class;
    }

    #[\Override]
    protected function toDatabase(object $value): string
    {
        \assert($value instanceof VerificationTokenId);

        return $value->toString();
    }

    #[\Override]
    protected function toPhp(string $value): object
    {
        return VerificationTokenId::fromString($value);
    }
}
