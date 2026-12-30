<?php

declare(strict_types=1);

namespace App\Tests\Functional\Collection;

use App\Catalog\Application\Command\SyncRegionalCodes;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Port\SetRepository;
use App\Shared\Application\CommandBus;

final class ProgressTest extends CollectionApiTestCase
{
    public function test_progress_for_followed_sets(): void
    {
        $demo1 = $this->loadDemoSets();
        $demo2 = static::getContainer()->get(SetRepository::class)->findByCode(GameCode::fromString('yugioh'), 'DEMO2')?->id()->toString();
        self::assertIsString($demo2);
        $this->registerAndConfirm('autre@exemple.fr');
        $this->login('autre@exemple.fr');
        $this->postJson('/api/collection/followed-sets', ['setId' => $demo1]);
        $this->quickEntry($demo1, '002*9');
        $this->postJson('/api/auth/logout');
        $this->loginAsMember();

        $this->client->request('GET', '/api/collection/progress');
        self::assertResponseStatusCodeSame(200);
        self::assertSame([], $this->responseList());

        // 005 in two rarities and two languages is one card: 4 copies, 3 duplicates; 001 once.
        $this->quickEntry($demo1, '005*2+005 ur+001', 'fr');
        $this->quickEntry($demo1, '005', 'en');
        $this->postJson('/api/collection/followed-sets', ['setId' => $demo1]);
        $this->postJson('/api/collection/followed-sets', ['setId' => $demo2]);

        $this->client->request('GET', '/api/collection/progress');

        self::assertResponseStatusCodeSame(200);
        $progress = $this->responseList();
        usort($progress, static fn (mixed $a, mixed $b): int => (\is_array($a) ? $a['setId'] : '') <=> (\is_array($b) ? $b['setId'] : ''));
        $expected = [
            ['setId' => $demo1, 'cardCount' => 12, 'ownedCards' => 2, 'copies' => 5, 'duplicates' => 3],
            // DEMO2 was loaded when followed (queued commands run inline in tests); nothing held.
            ['setId' => $demo2, 'cardCount' => 6, 'ownedCards' => 0, 'copies' => 0, 'duplicates' => 0],
        ];
        usort($expected, static fn (array $a, array $b): int => $a['setId'] <=> $b['setId']);
        self::assertSame($expected, $progress);
    }

    public function test_progress_counts_a_set_followed_and_written_with_an_uppercase_identifier(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsMember();
        $this->quickEntry(strtoupper($demo1), '005*2+001', 'fr');
        self::assertResponseStatusCodeSame(201);
        $this->postJson('/api/collection/followed-sets', ['setId' => strtoupper($demo1)]);
        self::assertResponseStatusCodeSame(204);

        $this->client->request('GET', '/api/collection/progress');

        self::assertResponseStatusCodeSame(200);
        self::assertSame([['setId' => $demo1, 'cardCount' => 12, 'ownedCards' => 2, 'copies' => 3, 'duplicates' => 1]], $this->responseList());
    }

    public function test_holdings_of_a_set_no_longer_followed_are_kept_out_of_progress(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsMember();
        $this->postJson('/api/collection/followed-sets', ['setId' => $demo1]);
        $this->quickEntry($demo1, '001');
        $this->client->request('DELETE', '/api/collection/followed-sets/'.$demo1, server: ['CONTENT_TYPE' => 'application/json']);

        $this->client->request('GET', '/api/collection/progress');

        self::assertSame([], $this->responseList());
        self::assertCount(1, $this->holdingsOf($demo1), 'the holdings are kept');
    }

    /**
     * The fixture's French edition of DEMO1 (DMF, regional-codes.json) has 3 of its 12 cards: DMF-F001 is 002,
     * F002 is 001, F003 is 003. A French collector completes it; an English one completes DEMO1 as it is.
     */
    public function test_a_french_collector_completes_the_french_edition_and_an_english_one_the_set(): void
    {
        $demo1 = $this->loadDemoSets();
        static::getContainer()->get(CommandBus::class)->dispatch(new SyncRegionalCodes('yugioh'));

        $this->loginAsMember();
        $this->postJson('/api/collection/followed-sets', ['setId' => $demo1]);
        // 001 is in the French edition, 005 is not: held, it still counts in the copies.
        $this->quickEntry($demo1, '001+005*2', 'fr');

        $this->client->request('GET', '/api/collection/progress');
        self::assertResponseStatusCodeSame(200);
        self::assertSame([['setId' => $demo1, 'cardCount' => 3, 'ownedCards' => 1, 'copies' => 3, 'duplicates' => 1]], $this->responseList());

        $this->client->request('GET', '/api/catalog/sets/'.$demo1);
        $set = $this->responseJson();
        self::assertSame(['code' => 'DMF', 'cardCount' => 3], $set['frenchEdition']);
        self::assertIsArray($set['cards']);
        $french = array_column($set['cards'], 'frenchNumber', 'number');
        self::assertSame('F002', $french['001']);
        self::assertSame('F001', $french['002']);
        self::assertNull($french['005'], 'absent from the French edition');
        self::assertSame(['001', '002', '003'], \array_slice(array_keys($french), 0, 3), 'the API keeps the numbering of the set');

        $this->patchJson('/api/me', ['cardLanguage' => 'en']);
        self::assertResponseStatusCodeSame(200);

        $this->client->request('GET', '/api/collection/progress');
        self::assertSame([['setId' => $demo1, 'cardCount' => 12, 'ownedCards' => 2, 'copies' => 3, 'duplicates' => 1]], $this->responseList());
        $this->client->request('GET', '/api/catalog/sets/'.$demo1);
        self::assertSame(['code' => 'DMF', 'cardCount' => 3], $this->responseJson()['frenchEdition'], 'the catalogue is the same for everyone');
    }
}
