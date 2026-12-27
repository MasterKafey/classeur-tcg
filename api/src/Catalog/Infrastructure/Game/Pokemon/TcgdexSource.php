<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Game\Pokemon;

use App\Catalog\Application\Exception\ImageUnavailable;
use App\Catalog\Domain\Exception\CatalogSourceUnavailable;
use App\Catalog\Domain\Exception\InvalidSourceData;
use App\Catalog\Domain\Port\CatalogSource;
use App\Catalog\Domain\Port\SourceCard;
use App\Catalog\Domain\Port\SourcePrinting;
use App\Catalog\Domain\Port\SourceSet;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * TCGdex API (https://api.tcgdex.net/v2), through a client whose base URI, User-Agent and Accept header are
 * configured. The pace of the requests is the one of the shared HTTP transport.
 *
 * The list of sets gives neither the abbreviation nor the release date: each set is read once (French), and the sets
 * of the Pokémon TCG Pocket series are left out. A set takes one call per language, then one call per card.
 *
 * Images: the assets host serves one image per card, the base of which only the card detail gives. The source card
 * id is therefore that base ("fr/sv/sv10/001", language included), so that imageUrl() needs no call.
 */
final readonly class TcgdexSource implements CatalogSource
{
    private const string EXCLUDED_SERIES = 'tcgp';
    private const string ASSETS_PREFIX = 'https://assets.tcgdex.net/';
    // Path segments of letters, digits, ".", "_" and "-", never made of dots only ("." and ".." would move the path).
    private const string IMAGE_BASE = '/\A(?:fr|en)(?:\/(?!\.+(?:\/|\z))[A-Za-z0-9._-]+){3}\z/';
    private const string SET_REF = '/\A(?!\.+\z)[A-Za-z0-9._-]{1,32}\z/';
    private const string CARD_REF = '/\A(?!\.+\z)[A-Za-z0-9._-]{1,48}\z/';

    public function __construct(
        private HttpClientInterface $client,
        private PokemonRules $rules,
        private LoggerInterface $logger = new NullLogger(),
    ) {
    }

    public function listSets(): array
    {
        $excluded = [];
        foreach ($this->entries($this->get('fr/series/'.self::EXCLUDED_SERIES) ?? [], 'sets') as $set) {
            if (\is_string($set['id'] ?? null)) {
                $excluded[$set['id']] = true;
            }
        }

        $sets = [];
        $taken = [];
        foreach ($this->listOf($this->get('fr/sets')) as $entry) {
            $id = $entry['id'] ?? null;
            if (!\is_string($id) || 1 !== preg_match(self::SET_REF, $id) || isset($excluded[$id])) {
                continue;
            }

            // One set out of reach (5xx or transport error, after the client's retries) does not hide the others.
            try {
                $detail = $this->get('fr/sets/'.$id);
            } catch (CatalogSourceUnavailable) {
                $this->logger->warning('TCGdex set {set} skipped: its detail is unavailable.', ['set' => $id]);
                continue;
            }
            if (null === $detail) {
                continue;
            }
            $name = $this->rules->normalizeName(\is_string($detail['name'] ?? null) ? $detail['name'] : (\is_string($entry['name'] ?? null) ? $entry['name'] : ''));
            if ('' === $name) {
                continue;
            }

            $code = $this->codeOf($id, $detail['abbreviation'] ?? null, $taken);
            $taken[$code] = true;
            $date = \is_string($detail['releaseDate'] ?? null) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $detail['releaseDate']) : false;
            $count = \is_array($detail['cardCount'] ?? null) && \is_int($detail['cardCount']['total'] ?? null) ? $detail['cardCount']['total'] : 0;
            $sets[] = new SourceSet($code, $name, false === $date ? null : $date, $count, $id);
        }

        return $sets;
    }

    public function fetchSet(SourceSet|string $sourceRef, string $code): array
    {
        $ref = $sourceRef instanceof SourceSet ? $sourceRef->sourceRef : $sourceRef;
        if (1 !== preg_match(self::SET_REF, $ref)) {
            return [];
        }

        $french = $this->get('fr/sets/'.$ref);
        if (null === $french) {
            return [];
        }
        $english = $this->get('en/sets/'.$ref) ?? [];

        $englishNames = [];
        $englishImages = [];
        foreach ($this->entries($english, 'cards') as $card) {
            if (!\is_string($card['id'] ?? null)) {
                continue;
            }
            if (\is_string($card['name'] ?? null)) {
                $englishNames[$card['id']] = $this->rules->normalizeName($card['name']);
            }
            if (\is_string($card['image'] ?? null)) {
                $englishImages[$card['id']] = $card['image'];
            }
        }

        $cards = [];
        foreach ($this->entries($french, 'cards') as $entry) {
            $id = $entry['id'] ?? null;
            if (!\is_string($id) || 1 !== preg_match(self::CARD_REF, $id)) {
                continue;
            }
            $card = $this->cardOf($id, $entry, $englishNames[$id] ?? null, $englishImages[$id] ?? null);
            if (null !== $card) {
                $cards[] = $card;
            }
        }

        return $cards;
    }

    /** The TCGdex set id, unlike the abbreviation the code comes from, never changes. */
    public function hasStableSetRefs(): bool
    {
        return true;
    }

    public function imageUrl(SourceCard|string $sourceCardId): string
    {
        $id = $sourceCardId instanceof SourceCard ? $sourceCardId->sourceCardId : $sourceCardId;
        if (1 !== preg_match(self::IMAGE_BASE, $id)) {
            throw new ImageUnavailable('the card has no image on TCGdex');
        }

        // The fetcher accepts JPEG only and images are stored as .jpg: high.jpg is served as image/jpeg.
        return self::ASSETS_PREFIX.$id.'/high.jpg';
    }

    /**
     * @param array<mixed> $entry the card as listed by its set
     */
    private function cardOf(string $id, array $entry, ?string $englishName, ?string $englishImage): ?SourceCard
    {
        $number = $entry['localId'] ?? null;
        if (!\is_string($number) || '' === $number) {
            return null;
        }

        $detail = $this->get('fr/cards/'.$id);
        $inFrench = null !== $detail;
        if (null === $detail) {
            $detail = $this->get('en/cards/'.$id);
        }
        if (null === $detail) {
            return null;
        }

        $detailName = \is_string($detail['name'] ?? null) ? $this->rules->normalizeName($detail['name']) : '';
        $listedName = \is_string($entry['name'] ?? null) ? $this->rules->normalizeName($entry['name']) : '';
        $french = $inFrench ? ('' !== $detailName ? $detailName : $listedName) : ($englishName ?? $detailName);
        $english = $englishName ?? ($inFrench ? $french : $detailName);
        if ('' === $french && '' === $english) {
            return null;
        }
        $french = '' === $french ? $english : $french;
        $english = '' === $english ? $french : $english;

        // The image of the detail (French, else English), else the English one of the set listing.
        $image = $this->imageBase($detail['image'] ?? null);
        if ('' === $image) {
            $image = $this->imageBase($englishImage);
        }

        return new SourceCard(
            '' === $image ? $id : $image,
            $this->rules->numberFromSourceCode($number),
            ['fr' => $french, 'en' => $english],
            $this->rules->attributesFrom(array_filter($detail, is_string(...), \ARRAY_FILTER_USE_KEY)),
            $this->printingsOf($id, $detail),
        );
    }

    /** "https://assets.tcgdex.net/fr/sv/sv10/001" -> "fr/sv/sv10/001"; empty when it is not an image base. */
    private function imageBase(mixed $url): string
    {
        if (!\is_string($url) || !str_starts_with($url, self::ASSETS_PREFIX)) {
            return '';
        }
        $base = substr($url, \strlen(self::ASSETS_PREFIX));

        return 1 === preg_match(self::IMAGE_BASE, $base) ? $base : '';
    }

    /**
     * @param array<mixed> $detail
     *
     * @return list<SourcePrinting>
     */
    private function printingsOf(string $id, array $detail): array
    {
        $label = \is_string($detail['rarity'] ?? null) ? trim($detail['rarity']) : '';
        $rarity = $this->rules->rarityCodeFor($label) ?? $this->rules->defaultRarity();

        $onSkipped = function (string $type, ?string $foil) use ($id): void {
            $this->logger->warning('TCGdex variant ignored: unknown combination "{type}" / "{foil}" on card {card}.', ['type' => $type, 'foil' => $foil ?? '', 'card' => $id]);
        };

        $variants = [];
        $details = $detail['variants_detailed'] ?? null;
        foreach (\is_array($details) ? $details : [] as $variant) {
            if (!\is_array($variant) || !\is_string($variant['type'] ?? null)) {
                continue;
            }
            $third = \is_array($variant['thirdParty'] ?? null) ? $variant['thirdParty'] : [];
            $variants[] = [
                'type' => $variant['type'],
                'foil' => \is_string($variant['foil'] ?? null) ? $variant['foil'] : null,
                'cardmarket' => \is_int($third['cardmarket'] ?? null) ? $third['cardmarket'] : null,
            ];
        }

        if ([] !== $variants) {
            $versions = PokemonVariants::finishesOf($variants, $onSkipped);
        } else {
            $flags = \is_array($detail['variants'] ?? null) ? $detail['variants'] : [];
            $versions = PokemonVariants::fromFlags([
                'normal' => true === ($flags['normal'] ?? null),
                'holo' => true === ($flags['holo'] ?? null),
                'reverse' => true === ($flags['reverse'] ?? null),
            ]);
        }

        // A card always keeps one printing, so that its rarity is never lost.
        return array_map(
            static fn (array $v): SourcePrinting => new SourcePrinting($rarity, $v['finish'], '' === $label ? null : $label, $v['cardmarketId']),
            PokemonVariants::orBase($versions),
        );
    }

    /**
     * The abbreviation printed on the cards, else the official one, else the id, always in the storable form of a set
     * code (A-Z, 0-9 and "-", 12 characters at most). A code already given to a set of the list falls back to the
     * id, then to the id followed by a counter.
     *
     * @param array<string, true> $taken
     */
    private function codeOf(string $id, mixed $abbreviation, array $taken): string
    {
        $abbreviation = \is_array($abbreviation) ? $abbreviation : [];
        foreach (['localized', 'official'] as $key) {
            $value = $abbreviation[$key] ?? null;
            $code = \is_string($value) ? self::storable($value) : '';
            if ('' !== $code) {
                if (!isset($taken[$code])) {
                    return $code;
                }
                break;
            }
        }

        $base = self::storable($id);
        if ('' === $base) {
            $base = 'SET';
        }
        $code = $base;
        for ($n = 2; isset($taken[$code]); ++$n) {
            $suffix = '-'.$n;
            $code = rtrim(mb_substr($base, 0, 12 - \strlen($suffix)), '-').$suffix;
        }

        return $code;
    }

    /** "E&B" -> "E-B", "sv10.5b" -> "SV10-5B"; empty when nothing usable is left. */
    private static function storable(string $text): string
    {
        $code = (string) preg_replace('/[^A-Z0-9-]/', '-', mb_strtoupper(trim($text)));
        $code = trim((string) preg_replace('/-{2,}/', '-', $code), '-');

        return rtrim(mb_substr($code, 0, 12), '-');
    }

    /**
     * @param array<mixed>|null $body
     *
     * @return list<array<mixed>>
     */
    private function listOf(?array $body): array
    {
        if (null === $body || !array_is_list($body)) {
            throw new InvalidSourceData();
        }

        return array_values(array_filter($body, \is_array(...)));
    }

    /**
     * @param array<mixed> $body
     *
     * @return list<array<mixed>>
     */
    private function entries(array $body, string $key): array
    {
        $entries = $body[$key] ?? [];

        return \is_array($entries) ? array_values(array_filter($entries, \is_array(...))) : [];
    }

    /**
     * @return array<mixed>|null null for a resource TCGdex does not have (404)
     *
     * @throws CatalogSourceUnavailable
     * @throws InvalidSourceData
     */
    private function get(string $path): ?array
    {
        try {
            $response = $this->client->request('GET', $path, ['headers' => ['Accept' => 'application/json']]);
            $status = $response->getStatusCode();
            $content = $response->getContent(false);
        } catch (TransportExceptionInterface|HttpExceptionInterface $e) {
            throw new CatalogSourceUnavailable(previous: $e);
        }

        if (404 === $status) {
            return null;
        }
        if ($status >= 300) {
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

        return $decoded;
    }
}
