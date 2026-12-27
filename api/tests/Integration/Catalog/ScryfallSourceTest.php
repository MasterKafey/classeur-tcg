<?php

declare(strict_types=1);

namespace App\Tests\Integration\Catalog;

use App\Catalog\Domain\Exception\CatalogSourceUnavailable;
use App\Catalog\Domain\Exception\InvalidSourceData;
use App\Catalog\Domain\Finish;
use App\Catalog\Domain\Port\SourceCard;
use App\Catalog\Domain\Port\SourcePrinting;
use App\Catalog\Domain\Port\SourceSet;
use App\Catalog\Infrastructure\Game\Magic\MagicRules;
use App\Catalog\Infrastructure\Game\Magic\ScryfallCardMapper;
use App\Catalog\Infrastructure\Game\Magic\ScryfallSource;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class ScryfallSourceTest extends TestCase
{
    private const BASE_URI = 'https://api.scryfall.com/';

    /** @var list<array{path: string, query: array<string, string>, accept: bool}> */
    private array $requests = [];

    /** @param callable(string, array<string, string>): MockResponse $route path and query => response */
    private function source(callable $route): ScryfallSource
    {
        $client = new MockHttpClient(function (string $method, string $url, array $options) use ($route): MockResponse {
            $path = ltrim((string) parse_url($url, \PHP_URL_PATH), '/');
            parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);
            /** @var array<string, string> $query */
            $headers = array_map('strtolower', array_values(array_filter(\is_array($options['headers'] ?? null) ? $options['headers'] : [], 'is_string')));
            $this->requests[] = ['path' => $path, 'query' => $query, 'accept' => \in_array('accept: application/json', $headers, true)];

            return $route($path, $query);
        }, self::BASE_URI);

        return new ScryfallSource($client, $rules = new MagicRules(), new ScryfallCardMapper($rules));
    }

    private static function file(string $name, int $status = 200): MockResponse
    {
        return new MockResponse((string) file_get_contents(__DIR__.'/../../Fixtures/scryfall/'.$name.'.json'), ['http_code' => $status]);
    }

    /**
     * Routes the recorded search responses: the multi-language query, then page 1 and page 2 of the English one.
     *
     * @param array<string, string> $query
     */
    private static function mkmRoute(string $path, array $query): MockResponse
    {
        return match (true) {
            str_contains($query['q'], 'lang:') => self::file('search-multilang'),
            '2' === ($query['page'] ?? '1') => self::file('search-page-2'),
            default => self::file('search-page-1'),
        };
    }

    /**
     * @param list<SourceCard> $cards
     *
     * @return array<array-key, SourceCard>
     */
    private static function byNumber(array $cards): array
    {
        $result = [];
        foreach ($cards as $card) {
            $result[$card->number] = $card;
        }

        return $result;
    }

    /** @return list<Finish> */
    private static function finishes(SourceCard $card): array
    {
        return array_map(static fn (SourcePrinting $p): Finish => $p->finish, $card->printings);
    }

    public function test_list_sets_keeps_paper_sets_only_and_uppercases_the_code(): void
    {
        $sets = $this->source(static fn (): MockResponse => self::file('sets'))->listSets();

        self::assertSame(['MKM', 'MID'], array_map(static fn (SourceSet $s): string => $s->code, $sets));
        self::assertSame('mkm', $sets[0]->sourceRef);
        self::assertSame('2024-02-09', $sets[0]->releaseDate?->format('Y-m-d'));
        self::assertSame(451, $sets[0]->declaredCardCount);
        self::assertSame('sets', $this->requests[0]['path']);
        self::assertTrue($this->requests[0]['accept']);
    }

    public function test_fetch_set_follows_the_pagination_and_sends_the_expected_queries(): void
    {
        $cards = $this->source(self::mkmRoute(...))->fetchSet('mkm', 'MKM');

        self::assertSame(['1', '2', '169', '317z'], array_map(static fn (SourceCard $c): string => $c->number, $cards));
        self::assertCount(3, $this->requests);
        self::assertSame('cards/search', $this->requests[0]['path']);
        self::assertSame('e:mkm', $this->requests[0]['query']['q']);
        self::assertSame('prints', $this->requests[0]['query']['unique']);
        self::assertSame('true', $this->requests[0]['query']['include_extras']);
        self::assertSame('true', $this->requests[0]['query']['include_variations']);
        self::assertSame('2', $this->requests[1]['query']['page']);
        self::assertSame('e:mkm (lang:fr or lang:de or lang:it or lang:es or lang:pt)', $this->requests[2]['query']['q']);
        foreach ($this->requests as $request) {
            self::assertTrue($request['accept']);
        }
    }

    public function test_cards_carry_localized_names_attributes_and_cardmarket_id(): void
    {
        $cards = self::byNumber($this->source(self::mkmRoute(...))->fetchSet('mkm', 'MKM'));

        self::assertSame('Case of the Shattered Pact', $cards['1']->names['en'] ?? null);
        self::assertArrayNotHasKey('fr', $cards['1']->names, 'a missing localized name is absent');
        self::assertSame('Lamassu absoluteur', $cards['2']->names['fr']);
        self::assertSame('Freisprechender Lammasu', $cards['2']->names['de']);
        self::assertMatchesRegularExpression('/\A[0-9a-f-]{36}\z/', $cards['1']->sourceCardId);
        $keys = array_keys($cards['2']->attributes);
        sort($keys);
        self::assertSame(['family', 'tags'], $keys);
        self::assertNotNull($cards['1']->cardmarketId);
    }

    public function test_finishes_become_printings_with_the_rarity_code(): void
    {
        $cards = self::byNumber($this->source(self::mkmRoute(...))->fetchSet('mkm', 'MKM'));

        self::assertSame([Finish::Normal, Finish::Foil], self::finishes($cards['1']));
        self::assertSame('U', $cards['1']->printings[0]->rarity->toString());
        self::assertSame([Finish::Foil], self::finishes($cards['317z']));
        self::assertSame('R', $cards['317z']->printings[0]->rarity->toString());
    }

    public function test_double_faced_cards_join_the_face_names_and_use_the_face_attributes(): void
    {
        $source = $this->source(static fn (string $path, array $query): MockResponse => str_contains($query['q'], 'lang:') ? self::file('search-dfc-fr') : self::file('search-dfc'));

        $cards = $source->fetchSet('mid', 'MID');

        self::assertCount(1, $cards);
        self::assertSame('Ambitious Farmhand // Seasoned Cathar', $cards[0]->names['en']);
        self::assertSame('Fermière ambitieuse // Cathare aguerrie', $cards[0]->names['fr']);
        self::assertSame('creature', $cards[0]->attributes['family']);
        self::assertSame(['w'], $cards[0]->attributes['tags']);
        self::assertSame(
            'https://cards.scryfall.io/normal/front/5/4/54d4e7c3-294d-4900-8b70-faafda17cc33.jpg',
            $this->source(static fn (): MockResponse => self::file('sets'))->imageUrl($cards[0]->sourceCardId),
        );
    }

    public function test_a_double_faced_card_without_type_line_of_its_own_uses_the_one_of_its_front_face(): void
    {
        $withoutTypeLine = static function (): MockResponse {
            $body = json_decode((string) file_get_contents(__DIR__.'/../../Fixtures/scryfall/search-dfc.json'), true, 512, \JSON_THROW_ON_ERROR);
            self::assertIsArray($body);
            self::assertIsArray($body['data']);
            self::assertIsArray($body['data'][0]);
            unset($body['data'][0]['type_line']);

            return new MockResponse(json_encode($body, \JSON_THROW_ON_ERROR));
        };
        $source = $this->source(static fn (string $path, array $query): MockResponse => str_contains($query['q'], 'lang:') ? self::file('search-dfc-fr') : $withoutTypeLine());

        $cards = $source->fetchSet('mid', 'MID');

        self::assertSame('creature', $cards[0]->attributes['family']);
    }

    public function test_not_found_search_is_an_empty_set(): void
    {
        $source = $this->source(static fn (): MockResponse => self::file('search-not-found', 404));

        self::assertSame([], $source->fetchSet('zzzzzz', 'ZZZZZZ'));
    }

    public function test_rate_limit_and_server_errors_are_unavailable(): void
    {
        foreach ([429, 500, 503] as $status) {
            $source = $this->source(static fn (): MockResponse => new MockResponse('{"object":"error"}', ['http_code' => $status]));
            try {
                $source->fetchSet('mkm', 'MKM');
                self::fail('expected CatalogSourceUnavailable for '.$status);
            } catch (CatalogSourceUnavailable) {
                $this->addToAssertionCount(1);
            }
        }

        $this->expectException(CatalogSourceUnavailable::class);
        $this->source(static fn (): MockResponse => new MockResponse('{}', ['http_code' => 429]))->listSets();
    }

    public function test_transport_error_is_unavailable(): void
    {
        $this->expectException(CatalogSourceUnavailable::class);
        $this->source(static fn (): MockResponse => new MockResponse('', ['error' => 'connection refused']))->listSets();
    }

    public function test_malformed_json_is_invalid_source_data(): void
    {
        $this->expectException(InvalidSourceData::class);
        $this->source(static fn (): MockResponse => new MockResponse('<html>', ['http_code' => 200]))->listSets();
    }

    public function test_image_url_rejects_an_id_that_is_not_a_uuid(): void
    {
        $this->expectException(InvalidSourceData::class);
        $this->source(static fn (): MockResponse => self::file('sets'))->imageUrl('../../etc/passwd');
    }

    public function test_set_references_are_stable(): void
    {
        self::assertTrue($this->source(static fn (): MockResponse => throw new \LogicException('No request expected.'))->hasStableSetRefs(), 'one Scryfall set code per set');
        self::assertSame([], $this->requests);
    }
}
