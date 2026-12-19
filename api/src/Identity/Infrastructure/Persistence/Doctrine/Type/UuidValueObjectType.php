<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Persistence\Doctrine\Type;

use Doctrine\DBAL\Platforms\AbstractPlatform;

/**
 * Base of the Doctrine types storing a Uuid value object in a native UUID column.
 */
abstract class UuidValueObjectType extends StringValueObjectType
{
    /**
     * @param array<string, mixed> $column
     */
    #[\Override]
    public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
    {
        return $platform->getGuidTypeDeclarationSQL($column);
    }
}
