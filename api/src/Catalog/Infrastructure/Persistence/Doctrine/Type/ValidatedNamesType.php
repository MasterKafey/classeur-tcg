<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Persistence\Doctrine\Type;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\JsonType;

/**
 * Language -> name map of the names validated by hand on a card, stored as a JSON object ({} when empty).
 */
final class ValidatedNamesType extends JsonType
{
    public const NAME = 'catalog_validated_names';

    #[\Override]
    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (null === $value) {
            return null;
        }
        if (!\is_array($value)) {
            throw new \InvalidArgumentException('Expected an array of names.');
        }

        return json_encode((object) $value, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE);
    }

    /**
     * @return array<string, string>
     */
    #[\Override]
    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): array
    {
        $names = parent::convertToPHPValue($value, $platform);
        if (null === $names) {
            return [];
        }
        if (!\is_array($names)) {
            throw new \InvalidArgumentException('Expected a JSON object from the database.');
        }

        $kept = [];
        foreach ($names as $language => $name) {
            if (\is_string($name)) {
                $kept[(string) $language] = $name;
            }
        }

        return $kept;
    }
}
