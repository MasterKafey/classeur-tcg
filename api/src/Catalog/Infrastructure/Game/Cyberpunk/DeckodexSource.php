<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Game\Cyberpunk;

use App\Catalog\Application\Exception\ImageUnavailable;
use App\Catalog\Domain\Exception\CatalogSourceUnavailable;
use App\Catalog\Domain\Exception\InvalidSourceData;
use App\Catalog\Domain\Port\CatalogSource;
use App\Catalog\Domain\Port\SourceCard;
use App\Catalog\Domain\Port\SourceSet;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Deckodex API (https://deckodex.com/api/v1), through a client whose base URI, User-Agent and Accept header are
 * configured. The pace of the requests is the one of the shared HTTP transport.
 *
 * Deckodex asks to download the whole card list once and cache it: the list is read once an hour, and the sets, their
 * content and the image URLs all come from that copy. Only a valid response enters the cache.
 */
final readonly class DeckodexSource implements CatalogSource
{
    private const string CARDS_CACHE_KEY = 'deckodex_cyberpunk_cards';
    private const int CARDS_TTL = 3600;
    private const string IMAGE_PREFIX = 'https://img.deckodex.com/';

    public function __construct(
        private HttpClientInterface $client,
        private CacheInterface $cache,
        private CyberpunkRules $rules,
        private LoggerInterface $logger = new NullLogger(),
    ) {
    }

    public function listSets(): array
    {
        $sets = $this->get('cyberpunk/sets');

        return $this->catalog()->sets($sets, $this->logger);
    }

    public function fetchSet(SourceSet|string $sourceRef, string $code): array
    {
        return $this->catalog()->cardsOf($sourceRef instanceof SourceSet ? $sourceRef->sourceRef : $sourceRef);
    }

    /** A Deckodex set code never changes and is never shared. */
    public function hasStableSetRefs(): bool
    {
        return true;
    }

    public function imageUrl(SourceCard|string $sourceCardId): string
    {
        $id = $sourceCardId instanceof SourceCard ? $sourceCardId->sourceCardId : $sourceCardId;
        try {
            $url = $this->catalog()->imageUrlOf($id);
        } catch (CatalogSourceUnavailable|InvalidSourceData $e) {
            throw new ImageUnavailable('the Deckodex card list is unavailable', previous: $e);
        }
        if (null === $url || !str_starts_with($url, self::IMAGE_PREFIX)) {
            throw new ImageUnavailable('the card has no image on Deckodex');
        }

        return $url;
    }

    /**
     * The catalogue of the whole card list. It is read inside the cache callback: a failed or invalid download throws
     * there (CatalogSourceUnavailable, InvalidSourceData) and nothing is stored.
     */
    private function catalog(): DeckodexCatalog
    {
        return $this->cache->get(self::CARDS_CACHE_KEY, function (ItemInterface $item): DeckodexCatalog {
            $item->expiresAfter(self::CARDS_TTL);

            return DeckodexCatalog::fromCards($this->get('cyberpunk/cards'), $this->rules, $this->logger);
        });
    }

    /**
     * @return array<mixed>
     *
     * @throws CatalogSourceUnavailable
     * @throws InvalidSourceData
     */
    private function get(string $path): array
    {
        try {
            $response = $this->client->request('GET', $path);
            $status = $response->getStatusCode();
            $content = $response->getContent(false);
        } catch (TransportExceptionInterface|HttpExceptionInterface $e) {
            throw new CatalogSourceUnavailable(previous: $e);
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
