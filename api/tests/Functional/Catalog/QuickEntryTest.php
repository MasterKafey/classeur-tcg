<?php

declare(strict_types=1);

namespace App\Tests\Functional\Catalog;

use App\Catalog\Application\Command\SyncRegionalCodes;
use App\Shared\Application\CommandBus;

final class QuickEntryTest extends CatalogApiTestCase
{
    public function test_quick_entry_endpoint_requires_session(): void
    {
        $this->postJson('/api/catalog/sets/0197c4e0-5f3a-7b2c-9d1e-8a4b6c2d1e0f/quick-entry', ['text' => '001']);

        $this->assertProblem(401, 'unauthenticated');
    }

    public function test_quick_entry_reads_the_text_against_the_set(): void
    {
        $id = $this->loadDemoSets();
        $this->loginAsMember();

        $body = $this->postJson('/api/catalog/sets/'.$id.'/quick-entry', ['text' => '001*2+005 ur+999+005 zzz']);

        self::assertResponseStatusCodeSame(200);
        self::assertIsArray($body['lines']);
        self::assertCount(2, $body['lines']);
        [$first, $second] = $body['lines'];
        self::assertIsArray($first);
        self::assertIsArray($second);
        self::assertEqualsCanonicalizing(['printingId', 'cardId', 'number', 'rarityCode', 'rarityShortLabel', 'quantity', 'finish', 'cardNames'], array_keys($first));
        self::assertSame(['001', 'C', 2, 'normal'], [$first['number'], $first['rarityCode'], $first['quantity'], $first['finish']]);
        self::assertSame(['en' => 'Mistwarden Sentinel', 'fr' => 'Sentinelle Gardebrume'], $first['cardNames']);
        self::assertSame(['005', 'UR', 1], [$second['number'], $second['rarityCode'], $second['quantity']]);
        self::assertSame([
            ['token' => '999', 'reason' => 'unknown_number'],
            ['token' => '005 zzz', 'reason' => 'unknown_rarity'],
        ], $body['rejected']);
    }

    public function test_quick_entry_reads_the_numbers_printed_on_french_cards_once_the_regional_codes_are_known(): void
    {
        $id = $this->loadDemoSets();
        $this->loginAsMember();

        $this->postJson('/api/catalog/sets/'.$id.'/quick-entry', ['text' => 'DMF-F001']);
        self::assertSame([['token' => 'DMF-F001', 'reason' => 'unknown_number']], $this->responseJson()['rejected'], 'unknown before the synchronisation');

        static::getContainer()->get(CommandBus::class)->dispatch(new SyncRegionalCodes('yugioh'));
        $body = $this->postJson('/api/catalog/sets/'.$id.'/quick-entry', ['text' => 'DMF-F001*2 + dmf-f002 + DEMO1-EN003 + DMF-F099 + DMF-I001']);

        self::assertResponseStatusCodeSame(200);
        self::assertIsArray($body['lines']);
        self::assertSame([['002', 2], ['001', 1], ['003', 1]], array_map(static fn (mixed $line): array => \is_array($line) ? [$line['number'], $line['quantity']] : [], $body['lines']));
        self::assertSame([
            ['token' => 'DMF-F099', 'reason' => 'regional_number_unverified'],
            ['token' => 'DMF-I001', 'reason' => 'regional_number_unverified'],
        ], $body['rejected']);

        $this->client->request('GET', '/api/catalog/sets/'.$id);
        self::assertSame(['fr' => 'DMF'], $this->responseJson()['regionalCodes']);
    }

    public function test_quick_entry_on_unknown_set_is_404(): void
    {
        $this->loginAsMember();

        foreach (['0197c4e0-5f3a-7b2c-9d1e-8a4b6c2d1e0f', 'not-a-uuid'] as $id) {
            $this->postJson('/api/catalog/sets/'.$id.'/quick-entry', ['text' => '001']);
            $this->assertProblem(404, 'not_found');
        }
    }

    public function test_quick_entry_over_the_limits_is_422_quick_entry_too_long(): void
    {
        $id = $this->loadDemoSets();
        $this->loginAsMember();

        $this->postJson('/api/catalog/sets/'.$id.'/quick-entry', ['text' => str_repeat('a', 4001)]);
        $this->assertProblem(422, 'quick_entry_too_long');

        $this->postJson('/api/catalog/sets/'.$id.'/quick-entry', ['text' => implode('+', array_fill(0, 201, '001'))]);
        $this->assertProblem(422, 'quick_entry_too_long');
    }

    public function test_a_text_that_is_not_a_string_is_422_invalid_text(): void
    {
        $id = $this->loadDemoSets();
        $this->loginAsMember();

        foreach ([12, null, ['001'], true] as $text) {
            $this->postJson('/api/catalog/sets/'.$id.'/quick-entry', ['text' => $text]);

            self::assertResponseStatusCodeSame(422);
            self::assertSame(['field' => 'text', 'code' => 'invalid_text'], $this->firstViolation());
        }
        $this->postJson('/api/catalog/sets/'.$id.'/quick-entry');
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['field' => 'text', 'code' => 'invalid_text'], $this->firstViolation());
    }

    public function test_an_empty_text_reads_as_empty(): void
    {
        $id = $this->loadDemoSets();
        $this->loginAsMember();

        $body = $this->postJson('/api/catalog/sets/'.$id.'/quick-entry', ['text' => '']);

        self::assertResponseStatusCodeSame(200);
        self::assertSame(['lines' => [], 'rejected' => []], $body);
    }

    public function test_previews_are_limited_to_120_a_minute_per_user(): void
    {
        $id = $this->loadDemoSets();
        $this->loginAsMember();
        // 119 of the 120 previews of the minute already spent (sending them would take as long as the window).
        $limiter = static::getContainer()->get('limiter.quick_entry_preview');
        self::assertTrue($limiter->create($this->currentUserId())->consume(119)->isAccepted());

        $this->postJson('/api/catalog/sets/'.$id.'/quick-entry', ['text' => '001']);
        self::assertResponseStatusCodeSame(200);

        $this->postJson('/api/catalog/sets/'.$id.'/quick-entry', ['text' => '001']);
        $this->assertProblem(429, 'too_many_requests');
        self::assertResponseHasHeader('Retry-After');
    }

    public function test_previews_do_not_use_the_budget_of_collection_writes(): void
    {
        $id = $this->loadDemoSets();
        $this->loginAsMember();
        self::assertTrue(static::getContainer()->get('limiter.quick_entry_preview')->create($this->currentUserId())->consume(120)->isAccepted());

        $this->postJson('/api/collection/followed-sets', ['setId' => $id]);

        self::assertResponseStatusCodeSame(204);
    }
}
