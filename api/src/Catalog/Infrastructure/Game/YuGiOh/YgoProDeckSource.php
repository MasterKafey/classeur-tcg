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
use App\Catalog\Domain\RarityCode;
use JsonMachine\Exception\JsonMachineException;
use JsonMachine\Items;
use JsonMachine\JsonDecoder\ExtJsonDecoder;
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
 *
 * The source lists some Extended Art versions as a "New" rarity (a placeholder): such an entry becomes an EA
 * printing only when the confirmation (Yugipedia) finds an Extended Art of the card in the set; otherwise, or when
 * the lookup fails, it is ignored like any "New" entry, and logged.
 */
final readonly class YgoProDeckSource implements CatalogSource
{
    /** Languages whose names YGOPRODeck provides besides English (no Spanish). */
    private const LANGUAGES = ['fr', 'de', 'it', 'pt'];
    private const FULL_DATABASE_TTL = 86400;
    private const IMAGE_URL = 'https://images.ygoprodeck.com/images/cards/%s.jpg';
    private const PLACEHOLDER_RARITY = 'new';
    private const EXTENDED_ART = 'EA';

    public function __construct(
        private HttpClientInterface $client,
        private CacheInterface $cache,
        private YuGiOhRules $rules,
        private LoggerInterface $logger = new NullLogger(),
        private ?ExtendedArtConfirmation $extendedArt = null,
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
                (string) $code, // a numeric code became an integer array key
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
        $data ??= $this->fullDatabaseCardsOf($code);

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

    /** The reference is the set name: it changes, and several codes share it. */
    public function hasStableSetRefs(): bool
    {
        return false;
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
        $europeanNumbers = $this->europeanNumbers($data, $prefix);
        $cards = [];
        /** @var array<string, string> $placeholders number => source set code, of the cards listed with a "New" rarity */
        $placeholders = [];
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
                $number = \array_key_exists($setCode, $europeanNumbers) && \array_key_exists($id, $europeanNumbers[$setCode])
                    ? $europeanNumbers[$setCode][$id]
                    : $this->rules->numberFromSourceCode($setCode);
                if (null === $number) {
                    continue;
                }
                if (isset($cards[$number]) && $cards[$number]['id'] !== $id) {
                    continue;
                }
                $cards[$number] ??= ['id' => $id, 'names' => ['en' => $name], 'attributes' => $this->rules->attributesFrom(['type' => $card['type'] ?? null, 'race' => $card['race'] ?? null]), 'printings' => []];

                $sourceRarity = \is_string($entry['set_rarity'] ?? null) ? $entry['set_rarity'] : '';
                if (self::PLACEHOLDER_RARITY === strtolower($this->rules->normalizeName($sourceRarity))) {
                    $placeholders[$number] = $setCode;
                }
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

        foreach ($cards as $number => $card) {
            $sourceCode = $placeholders[$number] ?? null;
            if (null === $sourceCode || isset($card['printings'][self::EXTENDED_ART])) {
                continue;
            }
            if ($this->confirmsExtendedArt($code, $sourceCode, $card['names']['en'])) {
                $card['printings'][self::EXTENDED_ART] = new SourcePrinting(RarityCode::fromString(self::EXTENDED_ART), Finish::Normal);
                $cards[$number] = $card;
            }
        }

        return $cards;
    }

    /**
     * The early European printings number their cards with a region letter, in their own order (LOB-E002 is Skull
     * Servant, LOB-004 in North America). Such a number of a card the set holds without region letter is no number
     * of the set: it is skipped (null), else Skull Servant, met first, took 002 from Hitotsu-Me Giant. Some sets list
     * other cards in Europe only (WC4-002 Cipher Soldier, WC4-E002 Sinister Serpent): such a card keeps the letter
     * in its number ("E002") when the number is taken, so that both are kept, and the plain number otherwise.
     *
     * @param list<array<mixed>> $data
     *
     * @return array<string, array<string, ?string>> source set code => card id => number, null to skip the entry
     */
    private function europeanNumbers(array $data, string $prefix): array
    {
        /** @var list<array{string, string, string, string}> $entries set code, card id, number, region letters */
        $entries = [];
        foreach ($data as $card) {
            $id = self::cardId($card);
            foreach (\is_array($card['card_sets'] ?? null) ? $card['card_sets'] : [] as $entry) {
                $setCode = \is_array($entry) && \is_string($entry['set_code'] ?? null) ? $entry['set_code'] : '';
                if (null === $id || !str_starts_with($setCode, $prefix)) {
                    continue;
                }
                $rest = substr($setCode, \strlen($prefix));
                $number = $this->rules->numberFromSourceCode($setCode);
                $region = str_ends_with($rest, $number) ? substr($rest, 0, \strlen($rest) - \strlen($number)) : '';
                $entries[] = [$setCode, $id, $number, $region];
            }
        }

        /** @var array<string, array<string, true>> $main number => ids listed there without a single region letter */
        $main = [];
        /** @var array<string, true> $mainIds */
        $mainIds = [];
        foreach ($entries as [, $id, $number, $region]) {
            if (1 !== \strlen($region)) {
                $main[$number][$id] = true;
                $mainIds[$id] = true;
            }
        }

        $numbers = [];
        foreach ($entries as [$setCode, $id, $number, $region]) {
            if (1 !== \strlen($region)) {
                continue;
            }
            if (isset($mainIds[$id])) {
                $numbers[$setCode][$id] = null;
            } elseif (isset($main[$number])) {
                $numbers[$setCode][$id] = $region.$number;
            }
        }

        return $numbers;
    }

    private function confirmsExtendedArt(string $code, string $sourceCode, string $name): bool
    {
        $context = ['code' => $sourceCode, 'name' => $name];
        if (null === $this->extendedArt) {
            $this->logger->info('YGOPRODeck rarity "New" of {code} "{name}" ignored: no Extended Art confirmation.', $context);

            return false;
        }

        try {
            $confirmed = $this->extendedArt->confirmsExtendedArt($code, $name);
        } catch (\RuntimeException $e) {
            $this->logger->warning('YGOPRODeck rarity "New" of {code} "{name}" ignored: the Extended Art lookup failed.', [...$context, 'exception' => $e]);

            return false;
        }
        if (!$confirmed) {
            $this->logger->info('YGOPRODeck rarity "New" of {code} "{name}" ignored: no Extended Art found for it.', $context);
        }

        return $confirmed;
    }

    /** @return array<string, string> card id => decoded name; empty when the language is not available */
    private function localizedNames(string $setName, string $language, bool $fullDatabase): array
    {
        try {
            if ($fullDatabase) {
                return array_map($this->rules->normalizeName(...), $this->fullDatabaseNames($language));
            }
            $data = $this->cardsOfSet($setName, $language);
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

    /*
     * Full database fallback (the source refused the set filter).
     *
     * Memory budget: the raw download is tens of MB of JSON (descriptions, images, prices). It is never held whole:
     * the body is parsed as a stream (json-machine over the HTTP chunks, response not buffered) and each card is
     * reduced on the fly. English: one compact JSON string per card (id, name, type, race, set codes and
     * rarities), about 200 bytes, so ~3 MB for the ~13,000 cards; other languages: an id => name map, ~1 MB.
     * Each copy is cached for 24 hours in "cache.catalog_source", one key per language. Measured: +2.2 MB peak
     * for a 23.6 MB body of 3,000 cards (buffering it took +56 MB), so ~10-15 MB for the real database: well under
     * the 128 MB memory_limit of the php and worker containers (see YgoProDeckSourceTest).
     */

    /** @return list<array<mixed>> cards of the full database that have a set code starting with "<code>-" */
    private function fullDatabaseCardsOf(string $code): array
    {
        /** @var list<string> $packed */
        $packed = $this->cache->get('ygoprodeck_cardinfo_full_en', function (ItemInterface $item): array {
            $item->expiresAfter(self::FULL_DATABASE_TTL);
            $packed = [];
            $this->streamFullDatabase([], static function (array $card) use (&$packed): void {
                $packed[] = json_encode(self::reduce($card), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
            });

            return $packed;
        });

        $needle = '"'.$code.'-';
        $cards = [];
        foreach ($packed as $card) {
            if (str_contains($card, $needle)) {
                $decoded = json_decode($card, true);
                if (\is_array($decoded)) {
                    $cards[] = $decoded;
                }
            }
        }

        return $cards;
    }

    /** @return array<string, string> card id => raw name in that language */
    private function fullDatabaseNames(string $language): array
    {
        /** @var array<string, string> $names */
        $names = $this->cache->get('ygoprodeck_cardinfo_full_'.$language, function (ItemInterface $item) use ($language): array {
            $item->expiresAfter(self::FULL_DATABASE_TTL);
            $names = [];
            $this->streamFullDatabase(['language' => $language], static function (array $card) use (&$names): void {
                $id = self::cardId($card);
                if (null !== $id && \is_string($card['name'] ?? null)) {
                    $names[$id] = $card['name'];
                }
            });

            return $names;
        });

        return $names;
    }

    /**
     * Feeds each card of cardinfo.php to $each without ever holding the whole body.
     *
     * @param array<string, string>        $query
     * @param callable(array<mixed>): void $each
     *
     * @throws CatalogSourceUnavailable
     * @throws InvalidSourceData
     */
    private function streamFullDatabase(array $query, callable $each): void
    {
        try {
            $response = $this->client->request('GET', 'cardinfo.php', ['query' => $query, 'buffer' => false]);
            if ($response->getStatusCode() >= 300) {
                throw new CatalogSourceUnavailable();
            }

            $client = $this->client;
            $chunks = (static function () use ($client, $response): \Generator {
                foreach ($client->stream($response) as $chunk) {
                    if (!$chunk->isTimeout()) {
                        yield $chunk->getContent();
                    }
                }
            })();

            foreach (Items::fromIterable($chunks, ['pointer' => '/data', 'decoder' => new ExtJsonDecoder(true)]) as $card) {
                if (\is_array($card)) {
                    $each($card);
                }
            }
        } catch (TransportExceptionInterface|HttpExceptionInterface $e) {
            throw new CatalogSourceUnavailable(previous: $e);
        } catch (JsonMachineException $e) {
            throw new InvalidSourceData(previous: $e);
        }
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
