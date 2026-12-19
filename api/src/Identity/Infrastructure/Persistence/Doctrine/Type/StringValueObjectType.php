<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Persistence\Doctrine\Type;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Type;

/**
 * Base of the Doctrine types storing a string-backed value object as a plain string column.
 */
abstract class StringValueObjectType extends Type
{
    /**
     * @return class-string
     */
    abstract protected function valueObjectClass(): string;

    abstract protected function toDatabase(object $value): string;

    abstract protected function toPhp(string $value): object;

    /**
     * @param array<string, mixed> $column
     */
    #[\Override]
    public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
    {
        return $platform->getStringTypeDeclarationSQL($column);
    }

    #[\Override]
    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (null === $value) {
            return null;
        }

        $class = $this->valueObjectClass();
        if (!$value instanceof $class) {
            throw new \InvalidArgumentException(\sprintf('Expected an instance of %s.', $class));
        }

        return $this->toDatabase($value);
    }

    #[\Override]
    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?object
    {
        if (null === $value) {
            return null;
        }
        if (!\is_string($value)) {
            throw new \InvalidArgumentException('Expected a string from the database.');
        }

        return $this->toPhp($value);
    }
}
