<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Persistence\Doctrine\Type;

use App\Catalog\Domain\GameCode;
use App\Shared\Infrastructure\Persistence\Doctrine\Type\StringValueObjectType;

final class GameCodeType extends StringValueObjectType
{
    public const NAME = 'catalog_game_code';

    #[\Override]
    protected function valueObjectClass(): string
    {
        return GameCode::class;
    }

    #[\Override]
    protected function toDatabase(object $value): string
    {
        \assert($value instanceof GameCode);

        return $value->toString();
    }

    #[\Override]
    protected function toPhp(string $value): object
    {
        return GameCode::fromString($value);
    }
}
