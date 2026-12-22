<?php

declare(strict_types=1);

namespace App\Tests\Functional\Collection;

use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Port\SetRepository;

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
}
