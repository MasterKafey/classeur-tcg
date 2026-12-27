<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Game\Magic;

use App\Catalog\Domain\Exception\InvalidSourceData;
use App\Catalog\Domain\Port\CatalogSource;
use App\Catalog\Domain\Port\SourceCard;
use App\Catalog\Domain\Port\SourceSet;

/**
 * Synthetic Magic source (MAGIC_CATALOG_SOURCE=fixture): invented sets read from JSON files, every card
 * standing in with the same placeholder image of the fixtures directory. Never touches the network.
 */
final readonly class FixtureMagicSource implements CatalogSource
{
    private const SET_CODE = '/\A[A-Z0-9]{1,12}\z/';

    public function __construct(
        private string $directory,
        private MagicRules $rules,
        private ScryfallCardMapper $mapper,
    ) {
    }

    public function listSets(): array
    {
        $sets = [];
        foreach ($this->read('sets.json') as $set) {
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
            if (!\is_array($names)) {
                throw new InvalidSourceData();
            }

            $localized = [];
            foreach ($names as $language => $name) {
                if (\is_string($language) && \is_string($name)) {
                    $localized[$language] = $name;
                }
            }

            $cardmarketId = $card['cardmarket_id'] ?? null;
            $cards[] = new SourceCard(
                self::string($card, 'id'),
                self::string($card, 'number'),
                $localized,
                $this->rules->attributesFrom(['type_line' => $card['type_line'] ?? null, 'colors' => $card['colors'] ?? null]),
                $this->mapper->printingsOf($card['rarity'] ?? null, $card['finishes'] ?? null),
                \is_int($cardmarketId) ? $cardmarketId : null,
            );
        }

        return $cards;
    }

    /** It stands for Scryfall: one reference per set. */
    public function hasStableSetRefs(): bool
    {
        return true;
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
