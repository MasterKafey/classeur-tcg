<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Game\YuGiOh;

use App\Catalog\Domain\Exception\InvalidSourceData;
use App\Catalog\Domain\Finish;
use App\Catalog\Domain\Port\CatalogSource;
use App\Catalog\Domain\Port\SourceCard;
use App\Catalog\Domain\Port\SourcePrinting;
use App\Catalog\Domain\Port\SourceSet;

/**
 * Synthetic Yu-Gi-Oh! source (CATALOG_SOURCE=fixture): two invented sets read from JSON files and a
 * generated placeholder image. Never touches the network.
 */
final readonly class FixtureYuGiOhSource implements CatalogSource
{
    private const SET_CODE = '/\A[A-Z0-9]{1,12}\z/';

    public function __construct(
        private string $directory,
        private YuGiOhRules $rules,
    ) {
    }

    public function listSets(): array
    {
        $sets = [];
        foreach ($this->read('cardsets.json') as $set) {
            $code = self::string($set, 'code');
            $releaseDate = \DateTimeImmutable::createFromFormat('!Y-m-d', self::string($set, 'release_date'));
            $count = $set['card_count'] ?? null;
            if (!\is_int($count)) {
                throw new InvalidSourceData();
            }

            $sets[] = new SourceSet($code, self::string($set, 'name'), false === $releaseDate ? null : $releaseDate, $count, $code);
        }

        return $sets;
    }

    public function fetchSet(SourceSet|string $sourceRef, string $code): array
    {
        $ref = $sourceRef instanceof SourceSet ? $sourceRef->sourceRef : $sourceRef;
        if (1 !== preg_match(self::SET_CODE, $ref) || !is_file($this->directory.'/'.$ref.'.json')) {
            return [];
        }

        $cards = [];
        foreach ($this->read($ref.'.json') as $card) {
            $names = $card['names'] ?? null;
            $rarities = $card['rarities'] ?? null;
            if (!\is_array($names) || !\is_array($rarities)) {
                throw new InvalidSourceData();
            }

            $printings = [];
            foreach ($rarities as $rarity) {
                $code = \is_string($rarity) ? $this->rules->rarityCodeFor($rarity) : null;
                if (null !== $code) {
                    $printings[] = new SourcePrinting($code, Finish::Normal, $rarity);
                }
            }

            $localized = [];
            foreach ($names as $language => $name) {
                if (\is_string($language) && \is_string($name)) {
                    $localized[$language] = $name;
                }
            }

            $cards[] = new SourceCard(
                self::string($card, 'id'),
                self::string($card, 'number'),
                $localized,
                $this->rules->attributesFrom(['type' => $card['type'] ?? null, 'race' => $card['race'] ?? null]),
                $printings,
            );
        }

        return $cards;
    }

    /** It stands for YGOPRODeck, whose references are set names. */
    public function hasStableSetRefs(): bool
    {
        return false;
    }

    public function imageUrl(SourceCard|string $sourceCardId): string
    {
        return 'file://'.$this->directory.'/placeholder.jpg';
    }

    /** @return list<array<mixed>> */
    private function read(string $file): array
    {
        $content = file_get_contents($this->directory.'/'.$file);
        if (false === $content) {
            throw new InvalidSourceData();
        }

        try {
            $data = json_decode($content, true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new InvalidSourceData(previous: $e);
        }
        if (!\is_array($data) || !array_is_list($data)) {
            throw new InvalidSourceData();
        }

        return array_values(array_filter($data, \is_array(...)));
    }

    /** @param array<mixed> $data */
    private static function string(array $data, string $key): string
    {
        $value = $data[$key] ?? null;
        if (!\is_string($value) || '' === $value) {
            throw new InvalidSourceData();
        }

        return $value;
    }
}
