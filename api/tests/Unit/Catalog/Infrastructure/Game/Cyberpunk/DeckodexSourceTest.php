<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Infrastructure\Game\Cyberpunk;

use App\Catalog\Application\Exception\ImageUnavailable;
use App\Catalog\Domain\Exception\CatalogSourceUnavailable;
use App\Catalog\Domain\Exception\InvalidSourceData;
use App\Catalog\Domain\Port\SourceSet;
use App\Catalog\Infrastructure\Game\Cyberpunk\CyberpunkRules;
use App\Catalog\Infrastructure\Game\Cyberpunk\DeckodexSource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\Cache\ItemInterface;

/** Recorded (and one synthetic) Deckodex responses only: never the network. */
final class DeckodexSourceTest extends TestCase
{
    private const BASE = 'https://deckodex.com/api/v1/';

    /** @var list<string> requested paths, relative to the API base */
    private array $requests = [];

    public function test_lists_sets_with_one_download_of_each_list(): void
    {
        $sets = $this->source([self::fixture('sets.json'), self::fixture('cards.json')])->listSets();

        self::assertSame(['MS01', 'SD01', 'SD02', 'EOR01', 'NCB01', 'PRM01', 'PRR', 'TOP'], array_map(static fn (SourceSet $s): string => $s->code, $sets));
        self::assertSame(['cyberpunk/sets', 'cyberpunk/cards'], $this->requests);
    }

    public function test_fetch_set_and_image_url_reuse_the_cached_card_list(): void
    {
        $source = $this->source([self::fixture('sets.json'), self::fixture('cards.json')]);

        $source->listSets();

        self::assertCount(12, $source->fetchSet('MS01', 'MS01'));
        self::assertSame('https://img.deckodex.com/MS01-001_r-141-a1.webp', $source->imageUrl('MS01-001_r-141'));
        self::assertSame(['cyberpunk/sets', 'cyberpunk/cards'], $this->requests);
    }

    public function test_image_url_of_a_beta_is_the_one_the_source_gives(): void
    {
        $source = $this->source([self::fixture('cards.json')]);

        self::assertSame('https://img.deckodex.com/MS01-004-a1.webp', $source->imageUrl('MS01-004_preb-002'));
    }

    /** @return iterable<string, array{string}> */
    public static function cardsWithoutAUsableImage(): iterable
    {
        yield 'unknown card' => ['NOPE'];
        yield 'no image URL' => ['EDG-001'];
        yield 'image on another host' => ['EDG-003'];
    }

    #[DataProvider('cardsWithoutAUsableImage')]
    public function test_image_url_unavailable_in_the_synthetic_edge_payload(string $cardId): void
    {
        $source = $this->source([self::fixture('cards-edge.json')]);

        $this->expectException(ImageUnavailable::class);
        $source->imageUrl($cardId);
    }

    public function test_image_url_is_unavailable_when_the_card_list_is(): void
    {
        $source = $this->source([new MockResponse('', ['http_code' => 503])]);

        $this->expectException(ImageUnavailable::class);
        $source->imageUrl('MS01-001');
    }

    public function test_image_url_is_unavailable_when_the_card_list_is_invalid(): void
    {
        $source = $this->source([new MockResponse('pas du json')]);

        $this->expectException(ImageUnavailable::class);
        $source->imageUrl('MS01-001');
    }

    public function test_server_error_is_unavailable(): void
    {
        $source = $this->source([new MockResponse('', ['http_code' => 503])]);

        $this->expectException(CatalogSourceUnavailable::class);
        $source->listSets();
    }

    public function test_transport_error_is_unavailable(): void
    {
        $source = $this->source([new MockResponse('', ['error' => 'connection refused'])]);

        $this->expectException(CatalogSourceUnavailable::class);
        $source->listSets();
    }

    /** @return iterable<string, array{string}> */
    public static function invalidBodies(): iterable
    {
        yield 'not JSON' => ['pas du json'];
        yield 'not an object' => ['"cyberpunk"'];
        yield 'another game' => ['{"game":"gundam","cards":[]}'];
    }

    #[DataProvider('invalidBodies')]
    public function test_invalid_payload_is_invalid_source_data(string $body): void
    {
        $source = $this->source([new MockResponse($body)]);

        $this->expectException(InvalidSourceData::class);
        $source->fetchSet('MS01', 'MS01');
    }

    /** @return iterable<string, array{MockResponse, class-string<\Throwable>}> */
    public static function failedDownloads(): iterable
    {
        yield 'server error' => [new MockResponse('', ['http_code' => 503]), CatalogSourceUnavailable::class];
        yield 'invalid payload' => [new MockResponse('{"game":"gundam","cards":[]}'), InvalidSourceData::class];
    }

    /** @param class-string<\Throwable> $exception */
    #[DataProvider('failedDownloads')]
    public function test_a_failed_download_is_not_cached(MockResponse $failure, string $exception): void
    {
        $source = $this->source([$failure, self::fixture('cards.json')]);

        try {
            $source->fetchSet('MS01', 'MS01');
            self::fail('The first download should have failed.');
        } catch (\Throwable $e) {
            self::assertInstanceOf($exception, $e);
        }

        self::assertCount(12, $source->fetchSet('MS01', 'MS01'));
        self::assertSame(['cyberpunk/cards', 'cyberpunk/cards'], $this->requests);
    }

    public function test_the_card_list_is_cached_for_an_hour_under_its_key(): void
    {
        $cache = new ArrayAdapter();
        $before = microtime(true);

        $this->source([self::fixture('cards.json')], $cache)->fetchSet('MS01', 'MS01');

        $item = $cache->getItem('deckodex_cyberpunk_cards');
        self::assertTrue($item->isHit());
        $expiry = $item->getMetadata()[ItemInterface::METADATA_EXPIRY] ?? null;
        self::assertEqualsWithDelta($before + 3600, $expiry, 5);
    }

    public function test_unknown_set_ref_gives_no_card(): void
    {
        self::assertSame([], $this->source([self::fixture('cards.json')])->fetchSet('ZZZ', 'ZZZ'));
    }

    public function test_set_codes_are_stable(): void
    {
        self::assertTrue($this->source([])->hasStableSetRefs());
    }

    /** @param list<MockResponse> $responses served in order */
    private function source(array $responses, ?ArrayAdapter $cache = null): DeckodexSource
    {
        $this->requests = [];
        $client = new MockHttpClient(function (string $method, string $url) use (&$responses): MockResponse {
            $this->requests[] = substr($url, \strlen(self::BASE));

            return array_shift($responses) ?? self::fail('Unexpected request: '.$url);
        }, self::BASE);

        return new DeckodexSource($client, $cache ?? new ArrayAdapter(), new CyberpunkRules());
    }

    private static function fixture(string $file): MockResponse
    {
        return new MockResponse((string) file_get_contents(\dirname(__DIR__, 5).'/Fixtures/deckodex/'.$file));
    }
}
