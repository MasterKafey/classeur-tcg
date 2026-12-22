<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Persistence\Doctrine\Type;

use App\Catalog\Domain\LocalizedNames;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\JsonbType;

/**
 * Language -> name map of a card, stored as JSONB.
 */
final class LocalizedNamesType extends JsonbType
{
    public const NAME = 'catalog_localized_names';

    #[\Override]
    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (null === $value) {
            return null;
        }
        if (!$value instanceof LocalizedNames) {
            throw new \InvalidArgumentException('Expected a LocalizedNames.');
        }

        return parent::convertToDatabaseValue($value->toArray(), $platform);
    }

    #[\Override]
    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?LocalizedNames
    {
        $names = parent::convertToPHPValue($value, $platform);
        if (null === $names) {
            return null;
        }
        if (!\is_array($names)) {
            throw new \InvalidArgumentException('Expected a JSON object from the database.');
        }

        /** @var array<string, string> $names */
        return LocalizedNames::fromArray($names);
    }
}
