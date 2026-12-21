<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Game\Magic;

use App\Catalog\Domain\Exception\CatalogSourceUnavailable;
use App\Catalog\Domain\Exception\InvalidSourceData;
use App\Catalog\Domain\Finish;
use App\Catalog\Domain\Port\CatalogSource;
use App\Catalog\Domain\Port\SourceCard;
use App\Catalog\Domain\Port\SourcePrinting;
use App\Catalog\Domain\Port\SourceSet;
use App\Catalog\Domain\RarityCode;
use Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Scryfall API (https://scryfall.com/docs/api), through a client whose base URI, User-Agent and Accept header are
 * configured. The pace of the requests is the one of the shared HTTP transport.
 *
 * Returns the raw printings of the source: the set rules are applied by the synchronisation.
 */
final readonly class ScryfallSource implements CatalogSource
{
    /** Scryfall finish => finish of the catalogue. Any other finish is ignored. */
    public const array FINISHES = ['nonfoil' => Finish::Normal, 'foil' => Finish::Foil, 'etched' => Finish::Etched];

    /** Sets of these types are not part of the card collection. */
    private const array EXCLUDED_SET_TYPES = ['token', 'memorabilia', 'minigame', 'vanguard', 'alchemy'];
    /** Languages whose names are read besides English (Scryfall language code => key of the names). */
    private const string LANGUAGES_QUERY = 'lang:fr or lang:de or lang:it or lang:es or lang:pt';
    private const array LANGUAGES = ['fr', 'de', 'it', 'es', 'pt'];
    private const string API_PREFIX = 'https://api.scryfall.com/';
    private const string IMAGE_URL = 'https://cards.scryfall.io/normal/front/%s/%s/%s.jpg';
    private const string CARD_ID = '/\A[0-9a-f-]{36}\z/';
    /** Safety net against a source that would never stop paginating. */
    private const int MAX_PAGES = 200;

    public function __construct(
        private HttpClientInterface $client,
        private MagicRules $rules,
    ) {
    }

    public function listSets(): array
    {
        $body = $this->get('sets');
        $entries = $body['data'] ?? null;
        if (!\is_array($entries) || !array_is_list($entries)) {
            throw new InvalidSourceData();
        }

        $sets = [];
        foreach ($entries as $entry) {
            if (!\is_array($entry)) {
                throw new InvalidSourceData();
            }
            $code = \is_string($entry['code'] ?? null) ? $entry['code'] : '';
            $name = \is_string($entry['name'] ?? null) ? $this->rules->normalizeName($entry['name']) : '';
            $type = \is_string($entry['set_type'] ?? null) ? $entry['set_type'] : '';
            if (1 !== preg_match('/\A[a-z0-9]{1,6}\z/', $code) || '' === $name || false !== ($entry['digital'] ?? null) || \in_array($type, self::EXCLUDED_SET_TYPES, true)) {
                continue;
            }

            $date = \is_string($entry['released_at'] ?? null) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $entry['released_at']) : false;
            $count = \is_int($entry['card_count'] ?? null) ? $entry['card_count'] : 0;
            $sets[] = new SourceSet(strtoupper($code), $name, false === $date ? null : $date, $count, $code);
        }

        return $sets;
    }

    public function fetchSet(SourceSet|string $sourceRef, string $code): array
    {
        $ref = $sourceRef instanceof SourceSet ? $sourceRef->sourceRef : $sourceRef;
        if (1 !== preg_match('/\A[a-z0-9]{1,6}\z/', $ref)) {
            return [];
        }

        $english = $this->search(['q' => 'e:'.$ref, 'unique' => 'prints', 'include_extras' => 'true', 'include_variations' => 'true', 'order' => 'set']);
        if ([] === $english) {
            return [];
        }

        $localized = $this->localizedNames($ref);

        $cards = [];
        foreach ($english as $card) {
            $id = \is_string($card['id'] ?? null) ? $card['id'] : '';
            $number = \is_string($card['collector_number'] ?? null) ? $card['collector_number'] : '';
            $name = \is_string($card['name'] ?? null) ? $this->rules->normalizeName($card['name']) : '';
            if ('' === $id || '' === $number || '' === $name) {
                continue;
            }
            $faces = \is_array($card['card_faces'] ?? null) ? array_values($card['card_faces']) : [];
            $face = \is_array($faces[0] ?? null) ? $faces[0] : [];

            $cards[] = new SourceCard(
                $id,
                $number,
                ['en' => $name] + ($localized[$number] ?? []),
                $this->rules->attributesFrom([
                    'type_line' => $card['type_line'] ?? $face['type_line'] ?? null,
                    'colors' => $card['colors'] ?? $face['colors'] ?? null,
                ]),
                self::printingsOf($this->rules, $card['rarity'] ?? null, $card['finishes'] ?? null),
                \is_int($card['cardmarket_id'] ?? null) ? $card['cardmarket_id'] : null,
            );
        }

        return $cards;
    }

    public function imageUrl(SourceCard|string $sourceCardId): string
    {
        $id = $sourceCardId instanceof SourceCard ? $sourceCardId->sourceCardId : $sourceCardId;
        if (1 !== preg_match(self::CARD_ID, $id)) {
            throw new InvalidSourceData();
        }

        return \sprintf(self::IMAGE_URL, $id[0], $id[1], $id);
    }

    /**
     * One printing per known finish of the card. A rarity the rules do not know gets a generated code, labelled
     * with the name the source gives it; a card without rarity has no printing (the synchronisation gives it the
     * default rarity).
     *
     * @return list<SourcePrinting>
     */
    public static function printingsOf(MagicRules $rules, mixed $sourceRarity, mixed $sourceFinishes): array
    {
        if (!\is_string($sourceRarity) || !\is_array($sourceFinishes)) {
            return [];
        }
        $rarity = $rules->rarityCodeFor($sourceRarity) ?? self::generatedRarity($sourceRarity);
        if (null === $rarity) {
            return [];
        }

        $printings = [];
        foreach ($sourceFinishes as $sourceFinish) {
            $finish = \is_string($sourceFinish) ? self::FINISHES[$sourceFinish] ?? null : null;
            if (null !== $finish) {
                $printings[] = new SourcePrinting($rarity, $finish, $sourceRarity);
            }
        }

        return $printings;
    }

    private static function generatedRarity(string $sourceRarity): ?RarityCode
    {
        $slug = trim(substr(trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($sourceRarity)), '-'), 0, 40), '-');

        return '' === $slug ? null : RarityCode::fromString('X-'.$slug);
    }

    /**
     * @return array<string, array<string, string>> collector number => language => printed name
     */
    private function localizedNames(string $ref): array
    {
        $names = [];
        foreach ($this->search(['q' => \sprintf('e:%s (%s)', $ref, self::LANGUAGES_QUERY), 'unique' => 'prints', 'include_extras' => 'true', 'include_variations' => 'true']) as $card) {
            $language = $card['lang'] ?? null;
            $number = $card['collector_number'] ?? null;
            if (!\is_string($language) || !\in_array($language, self::LANGUAGES, true) || !\is_string($number)) {
                continue;
            }

            $name = $this->printedName($card);
            if (null !== $name) {
                $names[$number][$language] ??= $name;
            }
        }

        return $names;
    }

    /** @param array<mixed> $card */
    private function printedName(array $card): ?string
    {
        $name = $card['printed_name'] ?? null;
        if (!\is_string($name)) {
            $faces = [];
            foreach (\is_array($card['card_faces'] ?? null) ? $card['card_faces'] : [] as $face) {
                $faces[] = \is_array($face) && \is_string($face['printed_name'] ?? null) ? $face['printed_name'] : '';
            }
            $name = \in_array('', $faces, true) ? '' : implode(' // ', $faces);
        }
        $name = $this->rules->normalizeName($name);

        return '' === $name ? null : $name;
    }

    /**
     * Every card of a search, following the pagination. A search without result is an empty list.
     *
     * @param array<string, string> $query
     *
     * @return list<array<mixed>>
     */
    private function search(array $query): array
    {
        $cards = [];
        $body = $this->get('cards/search', $query, notFoundIsEmpty: true);
        for ($page = 1; null !== $body; ++$page) {
            $data = $body['data'] ?? null;
            if (!\is_array($data) || !array_is_list($data)) {
                throw new InvalidSourceData();
            }
            foreach ($data as $card) {
                if (\is_array($card)) {
                    $cards[] = $card;
                }
            }

            $next = $body['next_page'] ?? null;
            if (true !== ($body['has_more'] ?? false)) {
                break;
            }
            if (!\is_string($next) || !str_starts_with($next, self::API_PREFIX) || $page >= self::MAX_PAGES) {
                throw new InvalidSourceData();
            }
            $body = $this->get($next);
        }

        return $cards;
    }

    /**
     * @param array<string, string> $query
     *
     * @return array<mixed>|null null for a not_found error when $notFoundIsEmpty
     *
     * @throws CatalogSourceUnavailable
     * @throws InvalidSourceData
     */
    private function get(string $url, array $query = [], bool $notFoundIsEmpty = false): ?array
    {
        try {
            $response = $this->client->request('GET', $url, ['query' => $query, 'headers' => ['Accept' => 'application/json']]);
            $status = $response->getStatusCode();
            $content = $response->getContent(false);
        } catch (TransportExceptionInterface|HttpExceptionInterface $e) {
            throw new CatalogSourceUnavailable(previous: $e);
        }

        // 404 carries a JSON error body; 429, 5xx and anything else is the source being unavailable.
        if ($status >= 300 && 404 !== $status) {
            throw new CatalogSourceUnavailable();
        }

        try {
            $decoded = json_decode($content, true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new InvalidSourceData(previous: $e);
        }
        if (!\is_array($decoded)) {
            throw new InvalidSourceData();
        }

        if (404 === $status) {
            if ($notFoundIsEmpty && 'error' === ($decoded['object'] ?? null) && 'not_found' === ($decoded['code'] ?? null)) {
                return null;
            }

            throw new CatalogSourceUnavailable();
        }

        return $decoded;
    }
}
