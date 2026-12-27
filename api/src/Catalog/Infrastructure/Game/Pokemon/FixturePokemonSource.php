<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Game\Pokemon;

use App\Catalog\Domain\Exception\InvalidSourceData;
use App\Catalog\Domain\Port\CatalogSource;
use App\Catalog\Domain\Port\SourceCard;
use App\Catalog\Domain\Port\SourcePrinting;
use App\Catalog\Domain\Port\SourceSet;

/**
 * Synthetic Pokémon source (POKEMON_CATALOG_SOURCE=fixture): invented sets read from JSON files in the reduced
 * TCGdex format, every card standing in with the same placeholder image. Never touches the network.
 *
 * The product id of each version goes on its printing: the card itself has none, so a version without its own id
 * never inherits another one's product.
 */
final readonly class FixturePokemonSource implements CatalogSource
{
    private const SET_CODE = '/\A[A-Z0-9]{1,12}\z/';

    public function __construct(
        private string $directory,
        private PokemonRules $rules,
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

            $cards[] = new SourceCard(
                self::string($card, 'id'),
                self::string($card, 'localId'),
                $localized,
                $this->rules->attributesFrom(array_filter($card, \is_string(...), \ARRAY_FILTER_USE_KEY)),
                $this->printingsOf($card['rarity'] ?? null, $card['variants_detailed'] ?? null),
            );
        }

        return $cards;
    }

    /** It stands for TCGdex: one reference per set. */
    public function hasStableSetRefs(): bool
    {
        return true;
    }

    public function imageUrl(SourceCard|string $sourceCardId): string
    {
        return 'file://'.$this->directory.'/placeholder.jpg';
    }

    /** @return list<SourcePrinting> */
    private function printingsOf(mixed $sourceRarity, mixed $details): array
    {
        $label = \is_string($sourceRarity) ? $sourceRarity : '';
        $rarity = $this->rules->rarityCodeFor($label) ?? $this->rules->defaultRarity();

        $variants = [];
        foreach (\is_array($details) ? $details : [] as $variant) {
            if (!\is_array($variant) || !\is_string($variant['type'] ?? null)) {
                continue;
            }
            $variants[] = [
                'type' => $variant['type'],
                'foil' => \is_string($variant['foil'] ?? null) ? $variant['foil'] : null,
                'cardmarket' => \is_int($variant['cardmarket'] ?? null) ? $variant['cardmarket'] : null,
            ];
        }

        return array_map(
            static fn (array $v): SourcePrinting => new SourcePrinting($rarity, $v['finish'], '' === $label ? null : $label, $v['cardmarketId']),
            PokemonVariants::orBase(PokemonVariants::finishesOf($variants)),
        );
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
