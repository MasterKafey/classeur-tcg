<?php

declare(strict_types=1);

namespace App\Tests\Functional\Catalog;

use App\Catalog\Application\Port\PrintingImageRepository;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Port\SetRepository;
use App\Catalog\Domain\PrintingId;
use App\Catalog\Domain\RegionalCodes;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;

final class CatalogReadTest extends CatalogApiTestCase
{
    public function test_anonymous_gets_401_on_catalog_routes(): void
    {
        // Card images are the only public catalogue route (see ImagesTest).
        foreach (['/api/catalog/games', '/api/catalog/games/yugioh/sets', '/api/catalog/sets/0197c4e0-5f3a-7b2c-9d1e-8a4b6c2d1e0f'] as $uri) {
            $this->client->request('GET', $uri);
            $this->assertProblem(401, 'unauthenticated');
        }
    }

    public function test_list_games_returns_yugioh(): void
    {
        $this->loginAsMember();

        $this->client->request('GET', '/api/catalog/games');

        self::assertResponseStatusCodeSame(200);
        self::assertContains(['code' => 'yugioh', 'name' => 'Yu-Gi-Oh!'], $this->responseList());
    }

    public function test_list_games_returns_magic(): void
    {
        $this->loginAsMember();

        $this->client->request('GET', '/api/catalog/games');

        self::assertResponseStatusCodeSame(200);
        self::assertContains(['code' => 'magic', 'name' => 'Magic: The Gathering'], $this->responseList());
    }

    public function test_list_games_puts_yugioh_first_then_magic_then_pokemon_then_cyberpunk(): void
    {
        $this->loginAsMember();

        $this->client->request('GET', '/api/catalog/games');

        self::assertResponseStatusCodeSame(200);
        self::assertSame(['yugioh', 'magic', 'pokemon', 'cyberpunk'], array_column($this->responseList(), 'code'));
    }

    public function test_search_sets_ranks_and_limits_to_25(): void
    {
        $this->loadDemoSets();
        $this->loginAsMember();

        $this->client->request('GET', '/api/catalog/games/yugioh/sets');
        self::assertResponseStatusCodeSame(200);
        $all = $this->responseList();
        self::assertLessThanOrEqual(25, \count($all));
        $codes = array_column($all, 'code');
        // Most recent first: DEMO2 (2026-06) before DEMO1 (2026-01).
        self::assertLessThan(array_search('DEMO1', $codes, true), array_search('DEMO2', $codes, true));

        $this->client->request('GET', '/api/catalog/games/yugioh/sets?q=%20demo1%20');
        self::assertResponseStatusCodeSame(200);
        $found = $this->responseList();
        self::assertIsArray($found[0]);
        self::assertSame('DEMO1', $found[0]['code']);
        self::assertEqualsCanonicalizing(['id', 'game', 'code', 'name', 'releaseDate', 'declaredCardCount', 'status', 'regionalCodes', 'region'], array_keys($found[0]));
        self::assertSame('yugioh', $found[0]['game']);
    }

    public function test_search_tolerates_the_way_a_code_or_a_name_is_typed(): void
    {
        $this->saveSet('SD6', "Structure Deck: Spellcaster's Judgment", '2004-10-01');
        $this->loginAsMember();

        foreach (['SD06', 'SD 6', 'sd-6', 'judgment spellcaster'] as $q) {
            $this->client->request('GET', '/api/catalog/games/yugioh/sets?q='.rawurlencode($q));
            self::assertResponseStatusCodeSame(200);
            self::assertSame(['SD6'], array_column($this->responseList(), 'code'), $q);
            self::assertResponseHeaderSame('X-Has-More', 'false');
        }
    }

    public function test_a_set_is_found_by_its_french_code_which_the_api_gives(): void
    {
        $this->saveSet('LOB', 'Legend of Blue Eyes White Dragon', '2002-03-08', ['fr' => 'LDD', 'it' => 'LDD', 'pt' => 'LDB']);
        $this->saveSet('SDK', 'Starter Deck: Kaiba', '2002-03-29', ['fr' => 'DDK']);
        $this->saveSet('LDK2', 'Legendary Decks II', '2016-10-06');
        $this->loginAsMember();

        foreach (['LDD' => 'LOB', 'ldd' => 'LOB', 'DDK' => 'SDK'] as $q => $code) {
            $this->client->request('GET', '/api/catalog/games/yugioh/sets?q='.$q);
            self::assertResponseStatusCodeSame(200);
            $found = $this->responseList();
            self::assertIsArray($found[0]);
            self::assertSame($code, $found[0]['code'], $q);
        }

        $this->client->request('GET', '/api/catalog/games/yugioh/sets?q=LDD');
        $lob = $this->responseList()[0];
        self::assertIsArray($lob);
        self::assertSame(['fr' => 'LDD', 'it' => 'LDD', 'pt' => 'LDB'], $lob['regionalCodes']);
        // Without regional codes, an empty JSON object (never a list).
        $this->client->request('GET', '/api/catalog/games/yugioh/sets?q=LDK2');
        self::assertStringContainsString('"regionalCodes":{}', (string) $this->client->getResponse()->getContent());
    }

    public function test_the_list_is_paged_with_offset(): void
    {
        for ($i = 1; $i <= 27; ++$i) {
            $this->saveSet(\sprintf('P%02d', $i), 'Page '.$i, \sprintf('2020-01-%02d', $i));
        }
        $this->loginAsMember();

        $this->client->request('GET', '/api/catalog/games/yugioh/sets');
        self::assertCount(25, $this->responseList());
        self::assertResponseHeaderSame('X-Has-More', 'true');

        $this->client->request('GET', '/api/catalog/games/yugioh/sets?offset=25');
        self::assertSame(['P02', 'P01'], array_column($this->responseList(), 'code'));
        self::assertResponseHeaderSame('X-Has-More', 'false');

        $this->client->request('GET', '/api/catalog/games/yugioh/sets?q=page&offset=26');
        self::assertSame(['P01'], array_column($this->responseList(), 'code'));

        // Anything but a positive integer reads as the start of the list.
        foreach (['-3', 'abc', '', '1.5'] as $offset) {
            $this->client->request('GET', '/api/catalog/games/yugioh/sets?offset='.$offset);
            self::assertResponseStatusCodeSame(200);
            self::assertCount(25, $this->responseList(), $offset);
        }
    }

    /**
     * @param array<string, string> $regionalCodes
     */
    private function saveSet(string $code, string $name, string $released, array $regionalCodes = []): Set
    {
        $set = Set::list(
            SetId::generate(),
            GameCode::fromString('yugioh'),
            $code,
            $name,
            new \DateTimeImmutable($released),
            1,
            'ref',
            new \DateTimeImmutable('2026-01-01 00:00:00+00:00'),
        );
        $set->changeRegionalCodes(RegionalCodes::fromArray($regionalCodes));
        static::getContainer()->get(SetRepository::class)->save($set);

        return $set;
    }

    public function test_unknown_game_is_404_not_found(): void
    {
        $this->loginAsMember();

        foreach (['nope', 'Not A Game!'] as $game) {
            $this->client->request('GET', '/api/catalog/games/'.rawurlencode($game).'/sets');
            $this->assertProblem(404, 'not_found');
        }
    }

    public function test_get_set_returns_cards_sorted_naturally_with_printings_and_image_urls(): void
    {
        $id = $this->loadDemoSets();
        $this->loginAsMember();

        $this->client->request('GET', '/api/catalog/sets/'.$id);

        self::assertResponseStatusCodeSame(200);
        $set = $this->responseJson();
        self::assertSame('DEMO1', $set['code']);
        self::assertSame([], $set['regionalCodes']);
        self::assertIsArray($set['cards']);
        $numbers = array_map(static fn (mixed $number): string => \is_string($number) ? $number : '', array_column($set['cards'], 'number'));
        self::assertNotSame([], $numbers);
        $sorted = $numbers;
        natsort($sorted);
        $sorted = array_values($sorted);
        self::assertSame($sorted, $numbers);
        self::assertSame('001', $numbers[0]);
        self::assertSame(['009', '010'], \array_slice($numbers, 8, 2));

        $card = $set['cards'][0];
        self::assertIsArray($card);
        self::assertEqualsCanonicalizing(['id', 'number', 'names', 'attributes', 'imageUrl', 'printings', 'frenchNumber'], array_keys($card));
        self::assertNull($card['frenchNumber'], 'DEMO1 has no French numbering until the regional codes are synchronised');
        self::assertNull($set['frenchEdition']);
        self::assertIsString($card['imageUrl']);
        self::assertMatchesRegularExpression('#^/api/catalog/images/yugioh/DEMO1/[A-Za-z0-9-]{1,10}\.jpg$#', $card['imageUrl']);
        self::assertIsArray($card['printings']);
        self::assertNotSame([], $card['printings']);
        self::assertIsArray($card['printings'][0]);
        self::assertIsArray($card['printings'][0]['rarity']);
        self::assertEqualsCanonicalizing(['code', 'label', 'shortLabel', 'prestige', 'quickHint'], array_keys($card['printings'][0]['rarity']));
        self::assertArrayHasKey('finish', $card['printings'][0]);
    }

    public function test_set_printings_carry_a_null_image_url_until_their_image_is_attached(): void
    {
        $id = $this->loadDemoSets();
        $this->loginAsMember();

        $this->client->request('GET', '/api/catalog/sets/'.$id);
        $printings = $this->printingsOf($this->responseJson());
        // Only the printing the fixture source gives an image to (DEMO1 006 SCR) has one after the synchronisation.
        $withImage = [];
        foreach ($printings as $printing) {
            self::assertArrayHasKey('imageUrl', $printing);
            if (null !== $printing['imageUrl']) {
                $withImage[] = $printing['imageUrl'];
            }
        }
        self::assertSame(['/api/catalog/images/yugioh/DEMO1/006-SCR.jpg'], $withImage);
        $without = array_keys(array_filter($printings, static fn (array $printing): bool => null === $printing['imageUrl']));
        self::assertNotSame([], $without);
        $first = $without[0];

        static::getContainer()->get(PrintingImageRepository::class)->attach(PrintingId::fromString($first), 'yugioh/DEMO1/001-EA.jpg');
        $this->client->request('GET', '/api/catalog/sets/'.$id);

        $urls = array_map(static fn (array $printing): mixed => $printing['imageUrl'], $this->printingsOf($this->responseJson()));
        self::assertSame('/api/catalog/images/yugioh/DEMO1/001-EA.jpg', $urls[$first]);
        self::assertCount(2, array_filter($urls, static fn (mixed $url): bool => null !== $url));
    }

    /**
     * @param array<mixed> $set
     *
     * @return array<string, array<mixed>> the printings of the set detail, by id
     */
    private function printingsOf(array $set): array
    {
        $printings = [];
        self::assertIsArray($set['cards']);
        foreach ($set['cards'] as $card) {
            self::assertIsArray($card);
            self::assertIsArray($card['printings']);
            foreach ($card['printings'] as $printing) {
                self::assertIsArray($printing);
                self::assertIsString($printing['id']);
                $printings[$printing['id']] = $printing;
            }
        }

        return $printings;
    }

    public function test_get_unknown_set_is_404_not_found(): void
    {
        $this->loginAsMember();

        foreach (['0197c4e0-5f3a-7b2c-9d1e-8a4b6c2d1e0f', 'not-a-uuid'] as $id) {
            $this->client->request('GET', '/api/catalog/sets/'.$id);
            $this->assertProblem(404, 'not_found');
        }
    }
}
