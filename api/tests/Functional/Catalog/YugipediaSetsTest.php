<?php

declare(strict_types=1);

namespace App\Tests\Functional\Catalog;

use App\Catalog\Application\Command\ForceSetSync;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Port\CardRepository;
use App\Catalog\Domain\Port\SetRepository;
use App\Catalog\Domain\SetId;
use App\Shared\Application\CommandBus;

/**
 * Sets added from Yugipedia, against the recorded pages of fixtures/catalog/yugioh/yugipedia-sets.json
 * (CATALOG_SOURCE=fixture: no network). A set added is listed; following it queues its content, and queued commands
 * run inline here: the cards are there once it is followed.
 */
final class YugipediaSetsTest extends CatalogApiTestCase
{
    private const URI = '/api/catalog/games/yugioh/yugipedia-sets';
    private const SK2 = 'Set Card Lists:Structure Deck: Kaiba Volume 2 (OCG-JP)';
    private const TP1 = 'Set Card Lists:Token Pack Version 1.0 (TCG-EN)';
    private const TP2 = 'Set Card Lists:Token Pack Version 2.0 (TCG-EN)';
    private const VJUMP = 'Set Card Lists:V Jump Edition 2 Token Pack (OCG-JP)';

    public function test_a_member_looks_up_sk2_adds_it_and_finds_its_cards_with_quick_entry_by_printed_number(): void
    {
        $this->loginAsMember();

        $this->client->request('GET', self::URI.'?q=SK2');
        self::assertResponseStatusCodeSame(200);
        self::assertSame([[
            'reference' => self::SK2,
            'page' => 'Structure Deck: Kaiba Volume 2',
            'name' => 'Structure Deck: Kaiba Volume 2',
            'code' => 'SK2',
            'region' => 'JP',
            'cardCount' => 57,
            'releaseDate' => '2003-12-11',
            'addable' => true,
            'refusal' => null,
            'existingSetId' => null,
            'existingSetCode' => null,
        ]], $this->responseList());

        $added = $this->postJson(self::URI, ['reference' => self::SK2]);
        self::assertResponseStatusCodeSame(201);
        self::assertSame(['SK2', 'Structure Deck: Kaiba Volume 2', 'JP', 57, 'listed'], [$added['code'], $added['name'], $added['region'], $added['declaredCardCount'], $added['status']]);
        $setId = $added['id'];
        self::assertIsString($setId);
        $stored = static::getContainer()->get(SetRepository::class)->get(SetId::fromString($setId));
        self::assertSame(['SK2-JP', $this->currentUserId()], [$stored->code(), $stored->addedBy()], 'stored apart from a future SK2 of the game source');

        // Part of the personal data of its author.
        $this->client->request('GET', '/api/me/export');
        self::assertSame([['setId' => $setId, 'game' => 'yugioh', 'code' => 'SK2', 'name' => 'Structure Deck: Kaiba Volume 2', 'region' => 'JP', 'source' => 'yugipedia', 'reference' => self::SK2]], $this->responseJson()['addedSets']);

        // Nothing read until someone follows it.
        $this->client->request('GET', '/api/catalog/sets/'.$setId);
        self::assertSame([], $this->responseJson()['cards']);
        $this->postJson('/api/collection/followed-sets', ['setId' => $setId]);
        self::assertResponseIsSuccessful();

        $this->client->request('GET', '/api/catalog/sets/'.$setId);
        self::assertResponseStatusCodeSame(200);
        $set = $this->responseJson();
        self::assertSame(['ready', 'JP'], [$set['status'], $set['region']]);
        self::assertIsArray($set['cards']);
        self::assertCount(57, $set['cards']);
        $lord = $set['cards'][13];
        self::assertIsArray($lord);
        self::assertSame('014', $lord['number']);
        self::assertSame(['en' => 'Lord of D.', 'fr' => 'Seigneur des D'], $lord['names']);
        self::assertSame('/api/catalog/images/yugioh/'.$stored->imageFolder().'/014.jpg', $lord['imageUrl'], 'the fixture placeholder stands for the Yugipedia file');
        self::assertIsArray($lord['printings']);
        self::assertIsArray($lord['printings'][0]);
        self::assertSame('/api/catalog/images/yugioh/'.$stored->imageFolder().'/014-C.jpg', $lord['printings'][0]['imageUrl']);

        $preview = $this->postJson('/api/catalog/sets/'.$setId.'/quick-entry', ['text' => 'SK2-014 + 020 + SK2-999']);
        self::assertResponseStatusCodeSame(200);
        self::assertIsArray($preview['lines']);
        self::assertSame([['014', 'C', 'Lord of D.'], ['020', 'UR', 'Shrink']], array_map(static fn (mixed $line): array => \is_array($line) && \is_array($line['cardNames']) ? [$line['number'], $line['rarityCode'], $line['cardNames']['en']] : [], $preview['lines']));
        self::assertSame([['token' => 'SK2-999', 'reason' => 'unknown_number']], $preview['rejected']);

        // The same set again: linked, never added twice.
        $this->client->request('GET', self::URI.'?q=SK2');
        $again = $this->responseList()[0];
        self::assertIsArray($again);
        self::assertSame([false, 'exists', $setId, 'SK2'], [$again['addable'], $again['refusal'], $again['existingSetId'], $again['existingSetCode']]);
        $this->postJson(self::URI, ['reference' => self::SK2]);
        $this->assertProblem(409, 'set_exists');
        self::assertSame($setId, $this->responseJson()['setId']);

        // Found by the catalogue search like any set.
        $this->client->request('GET', '/api/catalog/games/yugioh/sets?q=sk2');
        self::assertSame([$setId], array_map(static fn (mixed $s): mixed => \is_array($s) ? $s['id'] : null, $this->responseList()));
    }

    public function test_a_shared_code_offers_each_set_and_two_sets_of_one_code_live_side_by_side(): void
    {
        $this->loginAsMember();

        $this->client->request('GET', self::URI.'?q=TKN3');
        self::assertResponseStatusCodeSame(200);
        $found = $this->responseList();
        self::assertSame(
            [['V Jump Edition 2 Token Pack', 'JP', 3], ['Token Pack Version 1.0', 'EN', 7], ['Token Pack Version 2.0', 'EN', 9]],
            array_map(static fn (mixed $s): array => \is_array($s) ? [$s['name'], $s['region'], $s['cardCount']] : [], $found),
        );

        $first = $this->postJson(self::URI, ['reference' => self::TP1]);
        self::assertResponseStatusCodeSame(201);
        $this->postJson('/api/collection/followed-sets', ['setId' => $first['id']]);
        $second = $this->postJson(self::URI, ['reference' => self::TP2]);
        self::assertResponseStatusCodeSame(201);
        self::assertSame(['TKN3', 'TKN3'], [$first['code'], $second['code']], 'both show the code printed on their cards');

        $sets = static::getContainer()->get(SetRepository::class);
        self::assertIsString($second['id']);
        self::assertSame('TKN3-2', $sets->get(SetId::fromString($second['id']))->code(), 'stored under a code of its own');

        self::assertIsString($first['id']);
        $this->client->request('GET', '/api/catalog/sets/'.$first['id']);
        $tokens = $this->responseJson();
        self::assertIsArray($tokens['cards']);
        self::assertCount(7, $tokens['cards']);
        self::assertIsArray($tokens['cards'][0]);
        self::assertSame(['en' => 'Token (Grinder Token)', 'fr' => 'Jeton (Grinder Token)'], $tokens['cards'][0]['names']);
        self::assertSame('EN', $tokens['region']);
    }

    public function test_a_resync_keeps_the_card_ids_and_the_set_list_never_touches_the_set(): void
    {
        $this->loginAsMember();
        $added = $this->postJson(self::URI, ['reference' => self::TP1]);
        self::assertIsString($added['id']);
        $this->postJson('/api/collection/followed-sets', ['setId' => $added['id']]);
        $cards = static::getContainer()->get(CardRepository::class);
        $ids = static fn (): array => array_map(static fn ($card): string => $card->number().'='.$card->id()->toString(), $cards->ofSet(SetId::fromString($added['id'])));
        $before = $ids();
        sort($before);

        $bus = static::getContainer()->get(CommandBus::class);
        $bus->dispatch(new ForceSetSync($added['id']));
        $bus->dispatch(new \App\Catalog\Application\Command\SyncSetList('yugioh'));

        $after = $ids();
        sort($after);
        self::assertSame($before, $after);
        $set = static::getContainer()->get(SetRepository::class)->findByCode(GameCode::fromString('yugioh'), 'TKN3');
        self::assertNotNull($set);
        self::assertSame(['Token Pack Version 1.0', self::TP1], [$set->name(), $set->sourceRef()]);
    }

    public function test_what_cannot_be_added_is_refused(): void
    {
        $this->loginAsMember();

        $this->postJson(self::URI, ['reference' => 'Set Card Lists:Nowhere (TCG-EN)']);
        $this->assertProblem(404, 'yugipedia_set_not_found');
        $this->postJson(self::URI, ['reference' => 'Lord of D.']);
        $this->assertProblem(404, 'yugipedia_set_not_found');
        $this->postJson(self::URI, ['reference' => '']);
        $this->assertProblem(404, 'yugipedia_set_not_found');
        $this->postJson('/api/catalog/games/magic/yugipedia-sets', ['reference' => self::SK2]);
        $this->assertProblem(404, 'not_found');
        $this->client->request('GET', '/api/catalog/games/magic/yugipedia-sets?q=SK2');
        $this->assertProblem(404, 'not_found');

        $this->client->request('GET', self::URI.'?q=Lord%20of%20D.');
        self::assertResponseStatusCodeSame(200);
        self::assertSame([], $this->responseList());
    }

    public function test_anonymous_gets_401(): void
    {
        $this->client->request('GET', self::URI.'?q=SK2');
        $this->assertProblem(401, 'unauthenticated');
        $this->postJson(self::URI, ['reference' => self::SK2]);
        $this->assertProblem(401, 'unauthenticated');
    }

    public function test_the_sets_added_by_all_users_are_capped_per_day_and_a_failed_addition_costs_nothing(): void
    {
        // YUGIPEDIA_ADD_DAILY_LIMIT=3 in .env.test (50 by default).
        $this->loginAsMember();
        for ($i = 0; $i < 4; ++$i) {
            $this->postJson(self::URI, ['reference' => 'Set Card Lists:Nowhere '.$i.' (TCG-EN)']);
            $this->assertProblem(404, 'yugipedia_set_not_found');
        }
        $this->postJson(self::URI, ['reference' => self::SK2]);
        self::assertResponseStatusCodeSame(201);
        $this->postJson(self::URI, ['reference' => self::SK2]);
        $this->assertProblem(409, 'set_exists');
        $this->registerAndConfirm('marie@exemple.fr');
        $this->login('marie@exemple.fr');
        foreach ([self::TP1, self::TP2] as $reference) {
            $this->postJson(self::URI, ['reference' => $reference]);
            self::assertResponseStatusCodeSame(201);
        }

        $this->postJson(self::URI, ['reference' => self::VJUMP]);
        $this->assertProblem(429, 'too_many_requests');
        $this->postJson(self::URI, ['reference' => 'Set Card Lists:Elsewhere (TCG-EN)']);
        $this->assertProblem(404, 'yugipedia_set_not_found');
    }

    public function test_the_11th_addition_and_the_61st_lookup_of_the_hour_are_429(): void
    {
        $this->loginAsMember();

        // Every attempt counts, valid or not.
        for ($i = 0; $i < 10; ++$i) {
            $this->postJson(self::URI, ['reference' => 'Set Card Lists:Nowhere '.$i.' (TCG-EN)']);
            self::assertNotSame(429, $this->client->getResponse()->getStatusCode());
        }
        $this->postJson(self::URI, ['reference' => self::SK2]);
        $this->assertProblem(429, 'too_many_requests');

        for ($i = 0; $i < 60; ++$i) {
            $this->client->request('GET', self::URI.'?q=Nothing');
            self::assertNotSame(429, $this->client->getResponse()->getStatusCode());
        }
        $this->client->request('GET', self::URI.'?q=SK2');
        $this->assertProblem(429, 'too_many_requests');
    }
}
