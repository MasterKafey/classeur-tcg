<?php

declare(strict_types=1);

namespace App\Tests\Functional\Catalog;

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

    public function test_quick_entry_without_a_text_reads_as_empty(): void
    {
        $id = $this->loadDemoSets();
        $this->loginAsMember();

        $body = $this->postJson('/api/catalog/sets/'.$id.'/quick-entry', ['text' => 12]);

        self::assertResponseStatusCodeSame(200);
        self::assertSame(['lines' => [], 'rejected' => []], $body);
    }
}
