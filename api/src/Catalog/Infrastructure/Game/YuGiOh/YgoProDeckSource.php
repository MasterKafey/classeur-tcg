<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Game\YuGiOh;

use App\Catalog\Domain\Exception\CatalogSourceUnavailable;
use App\Catalog\Domain\Exception\InvalidSourceData;
use App\Catalog\Domain\Finish;
use App\Catalog\Domain\Port\CatalogSource;
use App\Catalog\Domain\Port\SourceCard;
use App\Catalog\Domain\Port\SourcePrinting;
use App\Catalog\Domain\Port\SourceSet;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * YGOPRODeck API v7 (https://db.ygoprodeck.com/api/v7/), through a client whose base URI and User-Agent are configured.
 *
 * Returns the raw printings of the source: the set rules and the default rarity are applied by the synchronisation.
 */
final readonly class YgoProDeckSource implements CatalogSource
{
    /** Languages whose names YGOPRODeck provides besides English (no Spanish). */
    private const LANGUAGES = ['fr', 'de', 'it', 'pt'];
    private const FULL_DATABASE_TTL = 86400;
    private const IMAGE_URL = 'https://images.ygoprodeck.com/images/cards/%s.jpg';

    public function __construct(
        private HttpClientInterface $client,
        private CacheInterface $cache,
        private YuGiOhRules $rules,
        private LoggerInterface $logger = new NullLogger(),
    ) {
    }

    public function listSets(): array
    {
        $entries = $this->get('cardsets.php');
        if (!array_is_list($entries)) {
            throw new InvalidSourceData();
        }

        /** @var array<string, array{name: string, count: int, date: mixed}> $chosen */
        $chosen = [];
        foreach ($entries as $entry) {
            if (!\is_array($entry)) {
                throw new InvalidSourceData();
            }
            $code = \is_string($entry['set_code'] ?? null) ? trim($entry['set_code']) : '';
            $name = \is_string($entry['set_name'] ?? null) ? $entry['set_name'] : '';
            if ('' === $code || '' === trim($name)) {
                continue;
            }
            $count = is_numeric($entry['num_of_cards'] ?? null) ? (int) $entry['num_of_cards'] : 0;

            $current = $chosen[$code] ?? null;
            if (null === $current || $count > $current['count'] || ($count === $current['count'] && strcmp($name, $current['name']) < 0)) {
                $chosen[$code] = ['name' => $name, 'count' => $count, 'date' => $entry['tcg_date'] ?? null];
            }
        }

        $sets = [];
        foreach ($chosen as $code => $entry) {
            $sets[] = new SourceSet(
                $code,
                $this->rules->normalizeName($entry['name']),
                self::date($entry['date']),
                $entry['count'],
                $entry['name'],
            );
        }

        return $sets;
    }

    public function fetchSet(SourceSet|string $sourceRef, string $code): array
    {
        $setName = $sourceRef instanceof SourceSet ? $sourceRef->sourceRef : $sourceRef;

        $data = $this->cardsOfSet($setName, null);
        $fullDatabase = null === $data;
        $data ??= $this->fullDatabase(null);

        $cards = $this->buildCards($data, $code);
        if ([] === $cards) {
            return [];
        }

        /** @var array<string, list<string>> $numbersById */
        $numbersById = [];
        foreach ($cards as $number => $card) {
            $numbersById[$card['id']][] = (string) $number;
        }
        /** @var array<string, array<string, string>> $localized number => language => name */
        $localized = [];
        foreach (self::LANGUAGES as $language) {
            foreach ($this->localizedNames($setName, $language, $fullDatabase) as $id => $name) {
                foreach ($numbersById[$id] ?? [] as $number) {
                    $localized[$number][$language] = $name;
                }
            }
        }

        uksort($cards, static fn (int|string $a, int|string $b): int => strnatcmp((string) $a, (string) $b));

        $result = [];
        foreach ($cards as $number => $card) {
            $result[] = new SourceCard(
                $card['id'],
                (string) $number,
                [...$card['names'], ...$localized[$number] ?? []],
                $card['attributes'],
                array_values($card['printings']),
            );
        }

        return $result;
    }

    public function imageUrl(SourceCard|string $sourceCardId): string
    {
        $id = $sourceCardId instanceof SourceCard ? $sourceCardId->sourceCardId : $sourceCardId;

        return \sprintf(self::IMAGE_URL, rawurlencode($id));
    }

    /**
     * @param list<array<mixed>> $data
     *
     * @return array<string, array{id: string, names: array<string, string>, attributes: array<string, mixed>, printings: array<string, SourcePrinting>}>
     */
    private function buildCards(array $data, string $code): array
    {
        $prefix = $code.'-';
        $cards = [];
        foreach ($data as $card) {
            $id = self::cardId($card);
            $name = \is_string($card['name'] ?? null) ? $this->rules->normalizeName($card['name']) : '';
            $sets = $card['card_sets'] ?? null;
            if (null === $id || '' === $name || !\is_array($sets)) {
                continue;
            }

            foreach ($sets as $entry) {
                $setCode = \is_array($entry) && \is_string($entry['set_code'] ?? null) ? $entry['set_code'] : '';
                if (!str_starts_with($setCode, $prefix)) {
                    continue;
                }
                $number = $this->rules->numberFromSourceCode($setCode);
                if (isset($cards[$number]) && $cards[$number]['id'] !== $id) {
                    continue;
                }
                $cards[$number] ??= ['id' => $id, 'names' => ['en' => $name], 'attributes' => $this->rules->attributesFrom(['type' => $card['type'] ?? null, 'race' => $card['race'] ?? null]), 'printings' => []];

                $sourceRarity = \is_string($entry['set_rarity'] ?? null) ? $entry['set_rarity'] : '';
                $rarity = $this->rules->rarityCodeFor($sourceRarity);
                if (null !== $rarity) {
                    $cards[$number]['printings'][$rarity->toString()] ??= new SourcePrinting(
                        $rarity,
                        Finish::Normal,
                        $this->rules->normalizeName($sourceRarity),
                    );
                }
            }
        }

        return $cards;
    }

    /** @return array<string, string> card id => decoded name; empty when the language is not available */
    private function localizedNames(string $setName, string $language, bool $fullDatabase): array
    {
        try {
            $data = $fullDatabase ? $this->fullDatabase($language) : $this->cardsOfSet($setName, $language);
        } catch (CatalogSourceUnavailable|InvalidSourceData $e) {
            $this->logger->info('YGOPRODeck names in "{language}" unavailable for "{set}".', ['language' => $language, 'set' => $setName, 'exception' => $e]);

            return [];
        }

        $names = [];
        foreach ($data ?? [] as $card) {
            $id = self::cardId($card);
            $name = \is_string($card['name'] ?? null) ? $this->rules->normalizeName($card['name']) : '';
            if (null !== $id && '' !== $name) {
                $names[$id] = $name;
            }
        }

        return $names;
    }

    /**
     * Cards of a set, filtered by the source. Null when the source refuses the filter (400), which happens
     * for set names it cannot match: the caller falls back to the full database.
     *
     * @return list<array<mixed>>|null
     */
    private function cardsOfSet(string $setName, ?string $language): ?array
    {
        $query = ['cardset' => $setName];
        if (null !== $language) {
            $query['language'] = $language;
        }

        return $this->cardData('cardinfo.php', $query, nullOn400: true);
    }

    /**
     * The whole card database (one language), reduced to what the sets need and cached for 24 hours.
     *
     * @return list<array<mixed>>
     */
    private function fullDatabase(?string $language): array
    {
        $key = 'ygoprodeck_cardinfo_full_'.($language ?? 'en');

        /** @var list<array<mixed>> $data */
        $data = $this->cache->get($key, function (ItemInterface $item) use ($language): array {
            $item->expiresAfter(self::FULL_DATABASE_TTL);
            $data = $this->cardData('cardinfo.php', null === $language ? [] : ['language' => $language], nullOn400: false) ?? [];

            return array_map(self::reduce(...), $data);
        });

        return $data;
    }

    /**
     * @param array<mixed> $card
     *
     * @return array<string, mixed>
     */
    private static function reduce(array $card): array
    {
        $sets = [];
        foreach (\is_array($card['card_sets'] ?? null) ? $card['card_sets'] : [] as $entry) {
            if (\is_array($entry)) {
                $sets[] = ['set_code' => $entry['set_code'] ?? null, 'set_rarity' => $entry['set_rarity'] ?? null];
            }
        }

        return [
            'id' => $card['id'] ?? null,
            'name' => $card['name'] ?? null,
            'type' => $card['type'] ?? null,
            'race' => $card['race'] ?? null,
            'card_sets' => $sets,
        ];
    }

    /**
     * @param array<string, string> $query
     *
     * @return list<array<mixed>>|null
     */
    private function cardData(string $path, array $query, bool $nullOn400): ?array
    {
        $body = $this->get($path, $query, $nullOn400);
        if (null === $body) {
            return null;
        }

        $data = $body['data'] ?? null;
        if (!\is_array($data) || !array_is_list($data)) {
            throw new InvalidSourceData();
        }

        return array_values(array_filter($data, \is_array(...)));
    }

    /**
     * @param array<string, string> $query
     *
     * @return ($nullOn400 is true ? array<mixed>|null : array<mixed>)
     *
     * @throws CatalogSourceUnavailable
     * @throws InvalidSourceData
     */
    private function get(string $path, array $query = [], bool $nullOn400 = false): ?array
    {
        try {
            $response = $this->client->request('GET', $path, ['query' => $query]);
            $status = $response->getStatusCode();
            if (400 === $status && $nullOn400) {
                return null;
            }
            if ($status >= 300) {
                throw new CatalogSourceUnavailable();
            }
            $content = $response->getContent(false);
        } catch (TransportExceptionInterface|HttpExceptionInterface $e) {
            throw new CatalogSourceUnavailable(previous: $e);
        }

        try {
            $decoded = json_decode($content, true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new InvalidSourceData(previous: $e);
        }
        if (!\is_array($decoded)) {
            throw new InvalidSourceData();
        }

        return $decoded;
    }

    /** @param array<mixed> $card */
    private static function cardId(array $card): ?string
    {
        $id = $card['id'] ?? null;

        return \is_int($id) || (\is_string($id) && ctype_digit($id)) ? (string) $id : null;
    }

    private static function date(mixed $value): ?\DateTimeImmutable
    {
        if (!\is_string($value)) {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return false !== $date && $date->format('Y-m-d') === $value ? $date : null;
    }
}
