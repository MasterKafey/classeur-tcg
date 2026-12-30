<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Persistence\Doctrine\Type;

use App\Catalog\Domain\RegionalCodes;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\JsonbType;

/**
 * Region -> code map of a set, stored as JSONB (an empty object when there is none).
 */
final class RegionalCodesType extends JsonbType
{
    public const NAME = 'catalog_regional_codes';

    #[\Override]
    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (null === $value) {
            return null;
        }
        if (!$value instanceof RegionalCodes) {
            throw new \InvalidArgumentException('Expected RegionalCodes.');
        }

        return json_encode((object) $value->toArray(), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE);
    }

    #[\Override]
    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?RegionalCodes
    {
        $codes = parent::convertToPHPValue($value, $platform);
        if (null === $codes) {
            return null;
        }
        if (!\is_array($codes)) {
            throw new \InvalidArgumentException('Expected a JSON object from the database.');
        }

        /** @var array<string, string> $codes */
        return RegionalCodes::fromArray($codes);
    }
}
