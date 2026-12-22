<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pricing\Infrastructure\Cardmarket;

use App\Pricing\Application\Exception\PriceSourceUnavailable;
use App\Pricing\Application\Port\GuideEntry;
use App\Pricing\Domain\Price;
use App\Pricing\Infrastructure\Cardmarket\CardmarketFileReader;
use App\Pricing\Infrastructure\Cardmarket\CardmarketPriceSource;
use App\Tests\Shared\FrozenClock;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpClient\Response\ResponseStream;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Symfony\Contracts\HttpClient\ResponseStreamInterface;

final class CardmarketPriceSourceTest extends TestCase
{
    private const PRODUCTS_URL = 'https://downloads.s3.cardmarket.com/productCatalog/productList/products_singles_3.json';
    private const GUIDE_URL = 'https://downloads.s3.cardmarket.com/productCatalog/priceGuide/price_guide_3.json';

    private string $directory;

    private FrozenClock $clock;

    /** @var list<string> */
    private array $requested = [];

    /** @var list<MockResponse> */
    private array $responses = [];

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/cardmarket-test-'.bin2hex(random_bytes(6));
        $this->clock = new FrozenClock('2026-12-20 06:00:00 Europe/Paris');
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory.'/*') ?: [] as $file) {
            unlink($file);
        }
        if (is_dir($this->directory)) {
            rmdir($this->directory);
        }
    }

    private function source(): CardmarketPriceSource
    {
        $client = new MockHttpClient(function (string $method, string $url): MockResponse {
            $this->requested[] = $method.' '.$url;
            $response = array_shift($this->responses);
            if (null === $response) {
                throw new \LogicException('Unexpected request: '.$url);
            }

            return $response;
        });

        return new CardmarketPriceSource($client, $this->clock, $this->directory, new CardmarketFileReader());
    }

    private function queue(MockResponse ...$responses): void
    {
        array_push($this->responses, ...$responses);
    }

    /** @param list<array<string, mixed>> $products */
    private static function productList(string $createdAt, array $products): MockResponse
    {
        return new MockResponse(json_encode(['version' => 1, 'createdAt' => $createdAt, 'products' => $products], \JSON_THROW_ON_ERROR));
    }

    /** @param list<array<string, mixed>> $entries */
    private static function guide(string $createdAt, array $entries): MockResponse
    {
        return new MockResponse(json_encode(['version' => 1, 'createdAt' => $createdAt, 'priceGuides' => $entries], \JSON_THROW_ON_ERROR));
    }

    /**
     * @param iterable<GuideEntry> $entries
     *
     * @return list<GuideEntry>
     */
    private static function entries(iterable $entries): array
    {
        $list = [];
        foreach ($entries as $entry) {
            $list[] = $entry;
        }

        return $list;
    }

    public function test_product_list_is_downloaded_from_the_exact_url_and_read(): void
    {
        $this->queue(self::productList('2026-12-20T02:12:31+0100', [
            ['idProduct' => 990001, 'name' => 'Dark Magician', 'idCategory' => 5, 'idExpansion' => 9902],
            ['idProduct' => 990002, 'name' => 'Trap Hole', 'idExpansion' => 9903],
        ]));

        $list = $this->source()->productList('yugioh', 3);

        self::assertSame(['GET '.self::PRODUCTS_URL], $this->requested);
        self::assertSame('2026-12-20T01:12:31+00:00', $list->createdAt->setTimezone(new \DateTimeZone('UTC'))->format(\DATE_ATOM));
        $products = [];
        foreach ($list->products as $product) {
            $products[] = [$product->game, $product->productId->toInt(), $product->name, $product->expansionId];
        }
        self::assertSame([['yugioh', 990001, 'Dark Magician', 9902], ['yugioh', 990002, 'Trap Hole', 9903]], $products);
        self::assertFileExists($this->directory.'/products_singles_3.json');
    }

    public function test_price_guide_is_downloaded_from_the_exact_url(): void
    {
        $this->queue(self::guide('2026-12-20T02:43:49+0100', []));

        $guide = $this->source()->priceGuide('yugioh', 3);

        self::assertSame(['GET '.self::GUIDE_URL], $this->requested);
        self::assertSame('2026-12-20', $guide->date);
        self::assertSame([], self::entries($guide->entries));
        self::assertFileExists($this->directory.'/price_guide_3.json');
    }

    public function test_a_second_call_within_20_hours_reuses_the_cache(): void
    {
        $this->queue(self::guide('2026-12-20T02:43:49+0100', []));
        $source = $this->source();
        $source->priceGuide('yugioh', 3);

        $this->clock->advance('+19 hours 59 minutes');
        $guide = $source->priceGuide('yugioh', 3);

        self::assertCount(1, $this->requested);
        self::assertSame('2026-12-20', $guide->date);
    }

    public function test_the_file_is_downloaded_again_after_20_hours(): void
    {
        $this->queue(self::guide('2026-12-20T02:43:49+0100', []), self::guide('2026-12-21T02:43:49+0100', []));
        $source = $this->source();
        $source->priceGuide('yugioh', 3);

        $this->clock->advance('+20 hours');
        $guide = $source->priceGuide('yugioh', 3);

        self::assertCount(2, $this->requested);
        self::assertSame('2026-12-21', $guide->date);
    }

    public function test_cache_age_is_the_file_modification_time(): void
    {
        mkdir($this->directory);
        $path = $this->directory.'/price_guide_3.json';
        file_put_contents($path, '{"createdAt": "2026-12-19T02:00:00+0100", "priceGuides": []}');
        touch($path, $this->clock->now()->modify('-21 hours')->getTimestamp());
        $this->queue(self::guide('2026-12-20T02:43:49+0100', []));

        self::assertSame('2026-12-20', $this->source()->priceGuide('yugioh', 3)->date);
        self::assertCount(1, $this->requested);
    }

    /** @return iterable<string, array{MockResponse}> */
    public static function brokenResponses(): iterable
    {
        yield 'server error' => [new MockResponse('{"createdAt": "2026-12-20T02:43:49+0100", "priceGuides": []}', ['http_code' => 500])];
        yield 'not found' => [new MockResponse('', ['http_code' => 404])];
        yield 'truncated body' => [new MockResponse('{"createdAt": "2026-12-20T02:43:49+0100", "priceGuides": [{"idProduct": 1, "avg": 0.5}', ['response_headers' => ['content-length' => '500']])];
        yield 'truncated without length' => [new MockResponse('{"createdAt": "2026-12-20T02:43:49+0100", "priceGuides": [{"idProduct": 1, "avg": 0.5}')];
        yield 'truncated after the array' => [new MockResponse('{"createdAt": "2026-12-20T02:43:49+0100", "priceGuides": [{"idProduct": 1, "avg": 0.5}]')];
        yield 'truncated after a field following the array' => [new MockResponse('{"createdAt": "2026-12-20T02:43:49+0100", "priceGuides": [], "version": 1')];
        yield 'invalid json' => [new MockResponse('{"createdAt": "2026-12-20T02:43:49+0100", "priceGuides": [{idProduct: 1}]}')];
        yield 'html page' => [new MockResponse('<html>maintenance</html>')];
        yield 'no createdAt' => [new MockResponse('{"priceGuides": []}')];
        yield 'invalid createdAt' => [new MockResponse('{"createdAt": "yesterday-ish", "priceGuides": []}')];
        yield 'no entries' => [new MockResponse('{"createdAt": "2026-12-20T02:43:49+0100"}')];
        yield 'larger than 100 MB' => [new MockResponse('{"createdAt": "2026-12-20T02:43:49+0100", "priceGuides": []}', ['response_headers' => ['content-length' => (string) (100 * 1024 * 1024 + 1)]])];
        yield 'transport error' => [new MockResponse([new \RuntimeException('connection reset')])];
    }

    #[DataProvider('brokenResponses')]
    public function test_a_failed_download_raises_and_keeps_the_previous_cache(MockResponse $response): void
    {
        mkdir($this->directory);
        $path = $this->directory.'/price_guide_3.json';
        $previous = '{"createdAt": "2026-12-19T02:00:00+0100", "priceGuides": []}';
        file_put_contents($path, $previous);
        touch($path, $this->clock->now()->modify('-1 day')->getTimestamp());
        $this->queue($response);

        try {
            $this->source()->priceGuide('yugioh', 3);
            self::fail('PriceSourceUnavailable expected');
        } catch (PriceSourceUnavailable) {
        }

        self::assertSame($previous, file_get_contents($path));
        self::assertSame([$path], glob($this->directory.'/*'), 'no temporary file left');
    }

    public function test_a_failed_first_download_leaves_no_file(): void
    {
        $this->queue(new MockResponse('{"createdAt": "2026-12-20T02:43:49+0100", "products": [', ['http_code' => 200]));

        try {
            $this->source()->productList('yugioh', 3);
            self::fail('PriceSourceUnavailable expected');
        } catch (PriceSourceUnavailable) {
        }

        self::assertSame([], glob($this->directory.'/*') ?: []);
    }

    public function test_two_simultaneous_downloads_both_produce_a_complete_file(): void
    {
        $entries = [];
        for ($id = 1; $id <= 2000; ++$id) {
            $entries[] = ['idProduct' => $id, 'avg' => 1.5];
        }
        $body = json_encode(['createdAt' => '2026-12-20T02:43:49+0100', 'priceGuides' => $entries], \JSON_THROW_ON_ERROR);
        // The first download has already written a first part when a second process downloads the same file.
        $this->queue(new MockResponse([substr($body, 0, 20000), substr($body, 20000)]), new MockResponse($body));
        $inner = [];
        $client = new class(new MockHttpClient(fn (string $method, string $url): MockResponse => array_shift($this->responses) ?? throw new \LogicException('Unexpected request')), function () use (&$inner): void {
            $inner = self::entries($this->source()->priceGuide('yugioh', 3)->entries);
        }) implements HttpClientInterface {
            private bool $interleaved = false;

            public function __construct(private readonly HttpClientInterface $client, private readonly \Closure $other)
            {
            }

            /** @param array<string, mixed> $options */
            public function request(string $method, string $url, array $options = []): ResponseInterface
            {
                return $this->client->request($method, $url, $options);
            }

            public function stream(ResponseInterface|iterable $responses, ?float $timeout = null): ResponseStreamInterface
            {
                return new ResponseStream((function () use ($responses, $timeout): \Generator {
                    foreach ($this->client->stream($responses, $timeout) as $response => $chunk) {
                        yield $response => $chunk;
                        if (!$this->interleaved && !$chunk->isFirst() && '' !== $chunk->getContent()) {
                            $this->interleaved = true;
                            ($this->other)();
                        }
                    }
                })());
            }

            /** @param array<string, mixed> $options */
            public function withOptions(array $options): static
            {
                return $this;
            }
        };

        $outer = self::entries((new CardmarketPriceSource($client, $this->clock, $this->directory, new CardmarketFileReader()))->priceGuide('yugioh', 3)->entries);

        self::assertCount(2000, $outer);
        self::assertCount(2000, $inner);
        self::assertSame($body, file_get_contents($this->directory.'/price_guide_3.json'));
        self::assertSame([$this->directory.'/price_guide_3.json'], glob($this->directory.'/*'), 'no temporary file left');
    }

    /** @return iterable<string, array{string}> */
    public static function damagedCaches(): iterable
    {
        yield 'truncated' => ['{"createdAt": "2026-12-20T02:00:00+0100", "priceGuides": [{"idProduct": 1, "avg": 0.5}'];
        yield 'invalid json' => ['{"createdAt": "2026-12-20T02:00:00+0100", "priceGuides": [{idProduct: 1}]}'];
        yield 'missing end' => ['{"createdAt": "2026-12-20T02:00:00+0100", "priceGuides": [], "version": 1'];
    }

    #[DataProvider('damagedCaches')]
    public function test_a_damaged_fresh_cache_is_deleted_and_downloaded_again_once(string $damaged): void
    {
        mkdir($this->directory);
        $path = $this->directory.'/price_guide_3.json';
        file_put_contents($path, $damaged);
        touch($path, $this->clock->now()->modify('-1 hour')->getTimestamp());
        $this->queue(self::guide('2026-12-20T02:43:49+0100', [['idProduct' => 7, 'avg' => 1.0]]));

        $entries = self::entries($this->source()->priceGuide('yugioh', 3)->entries);

        self::assertSame(['GET '.self::GUIDE_URL], $this->requested);
        self::assertSame([7], array_map(static fn (GuideEntry $entry): int => $entry->productId, $entries));
    }

    public function test_a_damaged_cache_whose_new_download_fails_is_removed_and_raises(): void
    {
        mkdir($this->directory);
        $path = $this->directory.'/price_guide_3.json';
        file_put_contents($path, '{"createdAt": "2026-12-20T02:00:00+0100", "priceGuides": [');
        touch($path, $this->clock->now()->modify('-1 hour')->getTimestamp());
        $this->queue(new MockResponse('', ['http_code' => 503]));

        try {
            $this->source()->priceGuide('yugioh', 3);
            self::fail('PriceSourceUnavailable expected');
        } catch (PriceSourceUnavailable) {
        }

        self::assertCount(1, $this->requested, 'one new download only');
        self::assertSame([], glob($this->directory.'/*') ?: []);
    }

    public function test_a_gzip_encoded_response_is_not_compared_with_its_compressed_length(): void
    {
        // The client inflates gzip bodies transparently, while content-length keeps the compressed size.
        $this->queue(new MockResponse('{"createdAt": "2026-12-20T02:43:49+0100", "priceGuides": [{"idProduct": 42, "avg": 1.5}]}', [
            'response_headers' => ['content-encoding' => 'gzip', 'content-length' => '40'],
        ]));

        $entries = self::entries($this->source()->priceGuide('yugioh', 3)->entries);

        self::assertSame([42], array_map(static fn (GuideEntry $entry): int => $entry->productId, $entries));
    }

    public function test_a_body_larger_than_100_mb_without_length_raises(): void
    {
        $chunk = str_repeat(' ', 1024 * 1024);
        $body = (static function () use ($chunk): \Generator {
            yield '{"createdAt": "2026-12-20T02:43:49+0100", "priceGuides": [';
            for ($i = 0; $i <= 100; ++$i) {
                yield $chunk;
            }
            yield ']}';
        })();
        $this->queue(new MockResponse($body));

        $this->expectException(PriceSourceUnavailable::class);
        $this->source()->priceGuide('yugioh', 3);
    }

    /** @return iterable<string, array{string, string}> */
    public static function createdAtDates(): iterable
    {
        yield 'after midnight UTC' => ['2026-12-20T00:30:00+0000', '2026-12-20'];
        yield 'before midnight UTC, after midnight in Paris' => ['2026-12-19T23:30:00+0000', '2026-12-20'];
        yield 'Paris offset' => ['2026-12-20T02:43:49+0100', '2026-12-20'];
        yield 'before midnight in Paris' => ['2026-12-19T22:59:59+0000', '2026-12-19'];
    }

    #[DataProvider('createdAtDates')]
    public function test_the_price_date_is_the_created_at_date_in_paris(string $createdAt, string $date): void
    {
        $this->queue(self::guide($createdAt, []));

        self::assertSame($date, $this->source()->priceGuide('yugioh', 3)->date);
    }

    public function test_guide_entries_are_converted_to_cents_with_foil_fields_apart(): void
    {
        $this->queue(self::guide('2026-12-20T02:43:49+0100', [
            [
                'idProduct' => 990101, 'idCategory' => 5,
                'avg' => 2.5, 'low' => 1.5, 'trend' => 2.4, 'avg1' => 2.6, 'avg7' => 2.45, 'avg30' => 2.556,
                'avg-foil' => 3.1, 'low-foil' => 2, 'trend-foil' => '3.0', 'avg1-foil' => null, 'avg7-foil' => 'n/a', 'avg30-foil' => -1,
            ],
            ['idProduct' => 990102, 'avg' => 7.0],
        ]));

        $entries = self::entries($this->source()->priceGuide('yugioh', 3)->entries);

        self::assertEquals([
            new GuideEntry(990101, new Price(250, 150, 240, 260, 245, 256), new Price(310, 200, 300, null, null, null)),
            new GuideEntry(990102, new Price(700, null, null, null, null, null), new Price(null, null, null, null, null, null)),
        ], $entries);
    }

    public function test_entries_without_a_valid_product_id_are_skipped(): void
    {
        $this->queue(self::guide('2026-12-20T02:43:49+0100', [
            ['avg' => 1.0],
            ['idProduct' => null, 'avg' => 1.0],
            ['idProduct' => 0, 'avg' => 1.0],
            ['idProduct' => -4, 'avg' => 1.0],
            ['idProduct' => '12', 'avg' => 1.0],
            ['idProduct' => 1.5, 'avg' => 1.0],
            ['idProduct' => 42, 'avg' => 1.0],
        ]));

        $entries = self::entries($this->source()->priceGuide('yugioh', 3)->entries);

        self::assertSame([42], array_map(static fn (GuideEntry $entry): int => $entry->productId, $entries));
    }

    public function test_products_without_a_valid_id_name_or_expansion_are_skipped(): void
    {
        $this->queue(self::productList('2026-12-20T02:12:31+0100', [
            ['name' => 'No Id', 'idExpansion' => 1],
            ['idProduct' => 0, 'name' => 'Zero', 'idExpansion' => 1],
            ['idProduct' => 5, 'name' => '', 'idExpansion' => 1],
            ['idProduct' => 6, 'name' => 'No Expansion'],
            ['idProduct' => 7, 'name' => 'Kept', 'idExpansion' => 2],
        ]));

        $names = [];
        foreach ($this->source()->productList('yugioh', 3)->products as $product) {
            $names[] = $product->name;
        }

        self::assertSame(['Kept'], $names);
    }
}
