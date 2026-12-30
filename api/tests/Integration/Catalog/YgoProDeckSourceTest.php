<?php

declare(strict_types=1);

namespace App\Tests\Integration\Catalog;

use App\Catalog\Domain\Exception\CatalogSourceUnavailable;
use App\Catalog\Domain\Exception\InvalidSourceData;
use App\Catalog\Domain\Finish;
use App\Catalog\Domain\Port\SourceCard;
use App\Catalog\Domain\Port\SourcePrinting;
use App\Catalog\Domain\Port\SourceSet;
use App\Catalog\Infrastructure\Game\YuGiOh\ExtendedArtConfirmation;
use App\Catalog\Infrastructure\Game\YuGiOh\YgoProDeckSource;
use App\Catalog\Infrastructure\Game\YuGiOh\YuGiOhRules;
use App\Tests\Catalog\ScriptedExtendedArtConfirmation;
use App\Tests\Shared\Http\RecordingResponseFactory;
use App\Tests\Shared\SpyLogger;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class YgoProDeckSourceTest extends KernelTestCase
{
    private const BASE_URI = 'https://db.ygoprodeck.com/api/v7/';

    /** @var list<array{path: string, query: array<string, string>}> */
    private array $requests = [];

    private ArrayAdapter $cache;

    protected function setUp(): void
    {
        $this->cache = new ArrayAdapter();
    }

    /**
     * @param callable(string, array<string, string>): MockResponse $route path and query => response
     */
    private function source(callable $route, ?ExtendedArtConfirmation $extendedArt = null, ?LoggerInterface $logger = null): YgoProDeckSource
    {
        $client = new MockHttpClient(function (string $method, string $url) use ($route): MockResponse {
            $path = (string) parse_url($url, \PHP_URL_PATH);
            parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);
            /** @var array<string, string> $query */
            $this->requests[] = ['path' => basename($path), 'query' => $query];

            return $route(basename($path), $query);
        }, self::BASE_URI);

        return new YgoProDeckSource($client, $this->cache, new YuGiOhRules(), $logger ?? new NullLogger(), $extendedArt);
    }

    private static function json(mixed $data, int $status = 200): MockResponse
    {
        return new MockResponse(json_encode($data, \JSON_THROW_ON_ERROR), ['http_code' => $status]);
    }

    private static function file(string $name, int $status = 200): MockResponse
    {
        return new MockResponse((string) file_get_contents(__DIR__.'/../../Fixtures/ygoprodeck/'.$name), ['http_code' => $status]);
    }

    private static function noCard(): MockResponse
    {
        return self::json(['error' => 'No card matching your query was found in the database.'], 400);
    }

    /**
     * @param list<SourceSet> $sets
     *
     * @return array<string, SourceSet>
     */
    private static function byCode(array $sets): array
    {
        $result = [];
        foreach ($sets as $set) {
            $result[$set->code] = $set;
        }

        return $result;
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

    /** @return list<string> */
    private static function rarities(SourceCard $card): array
    {
        return array_map(static fn (SourcePrinting $p): string => $p->rarity->toString(), $card->printings);
    }

    public function test_list_sets_keeps_the_entry_with_most_cards_for_a_duplicated_code_and_is_stable(): void
    {
        $entries = [
            ['set_name' => 'Starter Deck: Kaiba', 'set_code' => 'SDK', 'num_of_cards' => 50, 'tcg_date' => '2002-03-29'],
            ['set_name' => 'Starter Deck: Kaiba Reloaded', 'set_code' => 'SDK', 'num_of_cards' => 51, 'tcg_date' => '2002-06-01'],
            ['set_name' => 'Tied B', 'set_code' => 'TIE', 'num_of_cards' => 10],
            ['set_name' => 'Tied A', 'set_code' => 'TIE', 'num_of_cards' => 10],
        ];

        foreach ([$entries, array_reverse($entries)] as $response) {
            $sets = self::byCode($this->source(static fn (): MockResponse => self::json($response))->listSets());

            self::assertCount(2, $sets);
            self::assertSame('Starter Deck: Kaiba Reloaded', $sets['SDK']->name);
            self::assertSame(51, $sets['SDK']->declaredCardCount);
            self::assertSame('Starter Deck: Kaiba Reloaded', $sets['SDK']->sourceRef);
            self::assertSame('2002-06-01', $sets['SDK']->releaseDate?->format('Y-m-d'));
            self::assertSame('Tied A', $sets['TIE']->name);
        }
    }

    public function test_list_sets_keeps_a_numeric_set_code_as_a_string(): void
    {
        // PHP turns the array key "2013" into an integer: the real source lists such codes.
        $sets = $this->source(static fn (): MockResponse => self::json([
            ['set_name' => '2013 Collectible Tin', 'set_code' => '2013', 'num_of_cards' => 3],
        ]))->listSets();

        self::assertCount(1, $sets);
        self::assertSame('2013', $sets[0]->code);
    }

    public function test_list_sets_skips_entries_without_code_and_decodes_names(): void
    {
        $source = $this->source(static fn (): MockResponse => self::file('cardsets.json'));

        $sets = self::byCode($source->listSets());

        self::assertSame(['MAMO', 'L5DD', 'UMP'], array_keys($sets));
        self::assertSame("Legendary 5D's Decks", $sets['L5DD']->name);
        self::assertSame('Legendary 5D&apos;s Decks', $sets['L5DD']->sourceRef, 'the raw set_name is what the source knows');
        self::assertSame(127, $sets['L5DD']->declaredCardCount);
        self::assertSame('2019-08-08', $sets['L5DD']->releaseDate?->format('Y-m-d'));
        self::assertSame('Undated & Mystery Pack', $sets['UMP']->name);
        self::assertNull($sets['UMP']->releaseDate);
        self::assertSame([['path' => 'cardsets.php', 'query' => []]], $this->requests);
    }

    public function test_fetch_set_builds_cards_with_numbers_rarities_and_french_names(): void
    {
        $source = $this->source(static fn (string $path, array $query): MockResponse => match ($query['language'] ?? 'en') {
            'en' => self::file('cardinfo_mamo_excerpt.json'),
            'fr' => self::file('cardinfo_mamo_fr_excerpt.json'),
            default => self::noCard(),
        });

        $cards = self::byNumber($source->fetchSet(new SourceSet('MAMO', 'Maze of Memories', null, 180, 'Maze of Memories'), 'MAMO'));

        self::assertSame(['001', '010', '050', '100'], array_map(strval(...), array_keys($cards)), 'natural order of numbers');
        self::assertSame('46986414', $cards['001']->sourceCardId);
        self::assertSame(['en' => 'Dark Magician', 'fr' => 'Magicien Sombre'], $cards['001']->names);
        self::assertSame(['family' => 'monster', 'tags' => ['normal']], $cards['001']->attributes);
        self::assertSame(['UR', 'SCR'], self::rarities($cards['001']), 'one printing per rarity of the set, no duplicate, no other set');
        self::assertSame(Finish::Normal, $cards['001']->printings[0]->finish);
        self::assertSame(['en' => "Magician's Rod", 'fr' => 'Baguette du Magicien'], $cards['010']->names);
        self::assertSame(['C'], self::rarities($cards['010']));
        self::assertSame(['X-mosaic-rare'], self::rarities($cards['050']), 'unknown rarity kept, "New" ignored');
        self::assertSame(['en' => 'Pot of Duality', 'fr' => 'Pot de la Dualité'], $cards['050']->names);
        self::assertSame('Mosaic Rare', $cards['050']->printings[0]->sourceLabel);
        self::assertSame(['family' => 'spell', 'tags' => ['normal']], $cards['050']->attributes);
        self::assertSame([], $cards['100']->printings, 'no rarity kept: the sync applies the default one');

        self::assertSame(['Maze of Memories'], array_values(array_unique(array_map(static fn (array $r): string => $r['query']['cardset'], $this->requests))));
        self::assertSame(['en', 'fr', 'de', 'it', 'pt'], array_map(static fn (array $r): string => $r['query']['language'] ?? 'en', $this->requests));
    }

    public function test_a_new_rarity_becomes_the_extended_art_when_yugipedia_confirms_it(): void
    {
        $confirmation = new ScriptedExtendedArtConfirmation(['MAMS|Borreload Liberator Dragon' => true, 'MAMS|Unconfirmed Dragon' => false]);
        $logger = new SpyLogger();
        $source = $this->source(self::mams(...), $confirmation, $logger);

        $cards = self::byNumber($source->fetchSet('Magnificent Maestros', 'MAMS'));

        self::assertSame(['UR', 'STR', 'GMR', 'EA'], self::rarities($cards['016']), 'one Extended Art for the two "New" entries');
        self::assertSame(['UR'], self::rarities($cards['017']), 'not confirmed: "New" ignored as before');
        self::assertSame(['UR'], self::rarities($cards['018']), 'a "New" of another set is never looked up');
        self::assertSame(['MAMS|Borreload Liberator Dragon', 'MAMS|Unconfirmed Dragon'], $confirmation->asked, 'one lookup per card');
        self::assertSame(['MAMS-EN017 Unconfirmed Dragon'], self::ignored($logger));
    }

    public function test_a_failed_yugipedia_lookup_keeps_the_new_rarity_ignored(): void
    {
        $confirmation = new ScriptedExtendedArtConfirmation([], new \RuntimeException('Yugipedia down'));
        $logger = new SpyLogger();
        $source = $this->source(self::mams(...), $confirmation, $logger);

        $cards = self::byNumber($source->fetchSet('Magnificent Maestros', 'MAMS'));

        self::assertSame(['UR', 'STR', 'GMR'], self::rarities($cards['016']));
        self::assertSame(['UR'], self::rarities($cards['017']));
        self::assertSame(['MAMS-EN016 Borreload Liberator Dragon', 'MAMS-EN017 Unconfirmed Dragon'], self::ignored($logger));
    }

    public function test_without_yugipedia_a_new_rarity_is_ignored(): void
    {
        $cards = self::byNumber($this->source(self::mams(...))->fetchSet('Magnificent Maestros', 'MAMS'));

        self::assertSame(['UR', 'STR', 'GMR'], self::rarities($cards['016']));
    }

    /** @param array<string, string> $query */
    private static function mams(string $path, array $query): MockResponse
    {
        return 'en' === ($query['language'] ?? 'en') ? self::file('cardinfo_mams_excerpt.json') : self::noCard();
    }

    /** @return list<string> "<code> <name>" of each ignored "New" rarity */
    private static function ignored(SpyLogger $logger): array
    {
        $subjects = [];
        foreach ($logger->records as $record) {
            $code = $record['context']['code'] ?? null;
            $name = $record['context']['name'] ?? null;
            if (\is_string($code) && \is_string($name)) {
                $subjects[] = $code.' '.$name;
            }
        }

        return $subjects;
    }

    public function test_fetch_set_falls_back_to_full_database_filtered_by_code_prefix_on_400(): void
    {
        $source = $this->source(static fn (string $path, array $query): MockResponse => match (true) {
            isset($query['cardset']) => self::noCard(),
            !isset($query['language']) => self::file('cardinfo_l5dd_full_excerpt.json'),
            'fr' === $query['language'] => self::json(['data' => [['id' => 44508094, 'name' => 'Dragon Poussière d&apos;Étoile']]]),
            default => self::json(['data' => []]),
        });

        $cards = self::byNumber($source->fetchSet('Legendary 5D&apos;s Decks', 'L5DD'));

        self::assertSame(['001', 'A01'], array_keys($cards));
        self::assertSame("Dragon Poussière d'Étoile", $cards['A01']->names['fr']);
        self::assertSame(['UR'], self::rarities($cards['A01']));
        self::assertSame(['C'], self::rarities($cards['001']), 'L5DDX- entries belong to another set');
        self::assertSame(['family' => 'monster', 'tags' => ['tuner', 'effect']], $cards['001']->attributes);

        $requestsBefore = \count($this->requests);
        $source->fetchSet('Legendary 5D&apos;s Decks', 'L5DD');
        $fullDownloads = array_filter(
            \array_slice($this->requests, $requestsBefore),
            static fn (array $r): bool => !isset($r['query']['cardset']),
        );
        self::assertSame([], $fullDownloads, 'the full database is cached');
    }

    public function test_full_database_is_parsed_as_a_stream_with_bounded_memory(): void
    {
        $count = 3000;
        $description = str_repeat('Synthetic rules text. ', 360); // ~8 KB per card, ~24 MB in all
        $bodyBytes = 0;
        $chunks = [];
        $chunks[] = '{"data":[';
        for ($i = 1; $i <= $count; ++$i) {
            $chunks[] = (1 === $i ? '' : ',').json_encode([
                'id' => $i,
                'name' => 'Synthetic Card '.$i,
                'type' => 'Effect Monster',
                'race' => 'Warrior',
                'desc' => $description,
                'card_sets' => [['set_name' => 'Other', 'set_code' => 7 === $i ? 'BIG-EN007' : 'OTH-EN'.$i, 'set_rarity' => 'Common', 'set_price' => '1.00']],
                'card_images' => [['id' => $i, 'image_url' => 'https://images.example.invalid/'.$i.'.jpg']],
                'card_prices' => [['cardmarket_price' => '0.10', 'tcgplayer_price' => '0.12']],
            ], \JSON_THROW_ON_ERROR);
        }
        $chunks[] = ']}';
        foreach ($chunks as $chunk) {
            $bodyBytes += \strlen($chunk);
        }
        $source = $this->source(static function (string $path, array $query) use ($chunks): MockResponse {
            if (isset($query['cardset']) || isset($query['language'])) {
                return self::noCard();
            }

            return new MockResponse($chunks);
        });

        memory_reset_peak_usage();
        $before = memory_get_usage();
        $cards = $source->fetchSet('Big Synthetic Set', 'BIG');
        $growth = memory_get_peak_usage() - $before;

        self::assertCount(1, $cards);
        self::assertSame('007', $cards[0]->number);
        // The body chunks exist before the measure starts (MockResponse shares them), so the growth is what the source
        // adds: buffering the body (one string + decoded arrays) would add more than the body size itself.
        self::assertLessThan(8 * 1024 * 1024, $growth, \sprintf('%.1f MB added while reading a %.1f MB body: it must be streamed', $growth / 1048576, $bodyBytes / 1048576));
    }

    public function test_malformed_full_database_raises_invalid_source_data(): void
    {
        $source = $this->source(static fn (string $path, array $query): MockResponse => isset($query['cardset'])
            ? self::noCard()
            : new MockResponse('{"data": [{"id": 1, "name": "Cut'));

        $this->expectException(InvalidSourceData::class);
        $source->fetchSet('Legendary 5D&apos;s Decks', 'L5DD');
    }

    public function test_missing_localized_names_do_not_fail_the_set(): void
    {
        $source = $this->source(static fn (string $path, array $query): MockResponse => match ($query['language'] ?? 'en') {
            'en' => self::file('cardinfo_mamo_excerpt.json'),
            'fr' => self::noCard(),
            'de' => self::json(['error' => 'boom'], 500),
            'it' => new MockResponse('<html>not json</html>'),
            default => new MockResponse('', ['error' => 'connection reset']),
        });

        $cards = self::byNumber($source->fetchSet('Maze of Memories', 'MAMO'));

        self::assertSame(['en' => 'Dark Magician'], $cards['001']->names);
    }

    /**
     * WC4 (excerpt recorded on 2026-12-30): the North American promotional cards are WC4-001 to 003, the European ones
     * other cards numbered WC4-E001 to E003. Both are kept: the European ones under their own number.
     */
    public function test_european_cards_colliding_with_other_cards_keep_their_own_number(): void
    {
        $excerpt = json_decode((string) file_get_contents(__DIR__.'/../../Fixtures/ygoprodeck/cardinfo_wc4_excerpt.json'), true, 512, \JSON_THROW_ON_ERROR);
        \assert(\is_array($excerpt) && \is_array($excerpt['data']));

        foreach ([$excerpt['data'], array_reverse($excerpt['data'])] as $data) {
            $source = $this->source(static fn (string $path, array $query): MockResponse => ($query['language'] ?? 'en') === 'en'
                ? self::json(['data' => $data])
                : self::noCard());

            $cards = self::byNumber($source->fetchSet('Yu-Gi-Oh! World Championship Tournament 2004 promotional cards', 'WC4'));

            self::assertSame(['001', '002', '003', 'E001', 'E002', 'E003'], array_keys($cards), 'in either order of the source');
            self::assertSame('Cipher Soldier', $cards['002']->names['en']);
            self::assertSame('Sinister Serpent', $cards['E002']->names['en']);
            self::assertSame('8131171', $cards['E002']->sourceCardId);
            self::assertSame('Valkyrion the Magna Warrior', $cards['E001']->names['en']);
        }
    }

    public function test_a_european_number_of_a_card_already_in_the_set_adds_no_card(): void
    {
        // LOB-E002 is Skull Servant, which the set holds as LOB-004: its European number is no number of the set.
        $card = static fn (int $id, string $name, string ...$codes): array => ['id' => $id, 'name' => $name, 'type' => 'Normal Monster', 'race' => 'Zombie', 'card_sets' => array_map(
            static fn (string $code): array => ['set_name' => 'Legend of Blue Eyes White Dragon', 'set_code' => $code, 'set_rarity' => 'Common'],
            $codes,
        )];
        $data = [
            $card(1, 'Hitotsu-Me Giant', 'LOB-002', 'LOB-EN002'),
            $card(2, 'Skull Servant', 'LOB-004', 'LOB-E002', 'LOB-EN004'),
            $card(3, 'Only in Europe, no collision', 'LOB-E200'),
        ];
        foreach ([$data, array_reverse($data)] as $order) {
            $source = $this->source(static fn (string $path, array $query): MockResponse => ($query['language'] ?? 'en') === 'en' ? self::json(['data' => $order]) : self::noCard());

            $cards = self::byNumber($source->fetchSet('Legend of Blue Eyes White Dragon', 'LOB'));

            self::assertSame(['002', '004', '200'], array_map('strval', array_keys($cards)));
            self::assertSame('Hitotsu-Me Giant', $cards['002']->names['en'], 'LOB-E002 never takes 002, whatever the order of the source');
            self::assertSame('Skull Servant', $cards['004']->names['en']);
        }
    }

    public function test_fetch_set_returns_nothing_when_no_card_has_the_code(): void
    {
        $source = $this->source(static fn (string $path, array $query): MockResponse => isset($query['cardset'])
            ? self::noCard()
            : self::file('cardinfo_l5dd_full_excerpt.json'));

        self::assertSame([], $source->fetchSet('Nothing Here', 'ZZZ'));
    }

    public function test_server_error_raises_catalog_source_unavailable(): void
    {
        $source = $this->source(static fn (): MockResponse => self::json(['error' => 'down'], 503));

        $this->expectException(CatalogSourceUnavailable::class);
        $source->listSets();
    }

    public function test_transport_error_raises_catalog_source_unavailable(): void
    {
        $source = $this->source(static fn (): MockResponse => new MockResponse('', ['error' => 'timeout']));

        $this->expectException(CatalogSourceUnavailable::class);
        $source->fetchSet('Maze of Memories', 'MAMO');
    }

    public function test_malformed_json_raises_invalid_source_data(): void
    {
        $source = $this->source(static fn (): MockResponse => new MockResponse('{"data": [ oops'));

        $this->expectException(InvalidSourceData::class);
        $source->fetchSet('Maze of Memories', 'MAMO');
    }

    public function test_unexpected_shape_raises_invalid_source_data(): void
    {
        $source = $this->source(static fn (): MockResponse => self::json(['data' => 'not a list']));

        $this->expectException(InvalidSourceData::class);
        $source->listSets();
    }

    public function test_image_url_points_to_the_card_image(): void
    {
        $source = $this->source(static fn (): MockResponse => self::noCard());

        self::assertSame('https://images.ygoprodeck.com/images/cards/46986414.jpg', $source->imageUrl('46986414'));
        self::assertSame(
            'https://images.ygoprodeck.com/images/cards/7084129.jpg',
            $source->imageUrl(new SourceCard('7084129', '010', ['en' => 'x'], [], [])),
        );
    }

    public function test_requests_send_the_project_user_agent(): void
    {
        self::bootKernel();
        $container = static::getContainer();
        $responses = $container->get(RecordingResponseFactory::class);
        $responses->queue(self::file('cardsets.json'));

        // The wired HTTP stack of the real source (the test env selects the fixture source, see phpunit.dist.xml).
        $source = $container->get(YgoProDeckSource::class);
        $source->listSets();

        $requests = $responses->requests();
        self::assertCount(1, $requests);
        self::assertSame('https://db.ygoprodeck.com/api/v7/cardsets.php', $requests[0]['url']);
        self::assertContains('User-Agent: Classeur/1.0 (+https://github.com/MasterKafey/classeur-tcg)', $requests[0]['headers']);
        foreach ($requests[0]['headers'] as $header) {
            self::assertStringNotContainsString('@', $header, 'never an e-mail address');
        }
    }

    public function test_set_references_are_not_stable(): void
    {
        self::assertFalse($this->source(static fn (): MockResponse => throw new \LogicException('No request expected.'))->hasStableSetRefs(), 'the reference is the set name: it changes and several codes share it');
        self::assertSame([], $this->requests);
    }
}
