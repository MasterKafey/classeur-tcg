<?php

declare(strict_types=1);

namespace App\Tests\Functional\Collection;

use App\Collection\Domain\BatchId;

final class QuickEntriesTest extends CollectionApiTestCase
{
    public function test_quick_entry_returns_201_batch_and_holdings_reflect_it(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsMember();

        $batch = $this->quickEntry($demo1, '001*2+005 ur+001', 'fr');

        self::assertResponseStatusCodeSame(201);
        self::assertEqualsCanonicalizing(['id', 'kind', 'createdAt', 'undoneAt', 'set', 'totalApplied', 'movements'], array_keys($batch));
        self::assertSame('quick_entry', $batch['kind']);
        self::assertNull($batch['undoneAt']);
        self::assertIsString($batch['createdAt']);
        self::assertNotFalse(\DateTimeImmutable::createFromFormat(\DATE_ATOM, $batch['createdAt']));
        self::assertSame(['id' => $demo1, 'code' => 'DEMO1', 'name' => 'Demo Set: Mistwardens'], $batch['set']);
        self::assertSame(4, $batch['totalApplied']);
        self::assertIsArray($batch['movements']);
        self::assertCount(3, $batch['movements']);
        self::assertIsArray($batch['movements'][0]);
        self::assertEqualsCanonicalizing(
            ['printingId', 'number', 'rarityShortLabel', 'rarityCode', 'finish', 'language', 'requestedDelta', 'appliedDelta'],
            array_keys($batch['movements'][0]),
        );
        self::assertSame(
            [['001', 'C', 'fr', 2, 2], ['005', 'UR', 'fr', 1, 1], ['001', 'C', 'fr', 1, 1]],
            array_map(static function (mixed $movement): array {
                self::assertIsArray($movement);

                return [$movement['number'], $movement['rarityCode'], $movement['language'], $movement['requestedDelta'], $movement['appliedDelta']];
            }, $batch['movements']),
        );

        $common = $this->printingOf($demo1, '001');
        $ultra = $this->printingOf($demo1, '005 ur');
        $holdings = $this->holdingsOf($demo1);
        usort($holdings, static fn (array $a, array $b): int => [$a['printingId'], $a['language']] <=> [$b['printingId'], $b['language']]);
        $expected = [
            ['printingId' => $common, 'language' => 'fr', 'quantity' => 3],
            ['printingId' => $ultra, 'language' => 'fr', 'quantity' => 1],
        ];
        usort($expected, static fn (array $a, array $b): int => $a['printingId'] <=> $b['printingId']);
        self::assertSame($expected, $holdings);
    }

    public function test_quick_entry_invalid_is_422_with_rejected_tokens(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsMember();

        $body = $this->quickEntry($demo1, '001*2+999+005 zzz');

        $this->assertProblem(422, 'quick_entry_invalid');
        self::assertSame([
            ['token' => '999', 'reason' => 'unknown_number'],
            ['token' => '005 zzz', 'reason' => 'unknown_rarity'],
        ], $body['rejected']);
        self::assertSame([], $this->holdingsOf($demo1));
        $this->client->request('GET', self::BATCHES);
        self::assertSame([], $this->responseList());
    }

    public function test_empty_quick_entry_is_422_without_rejected_tokens(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsMember();

        $body = $this->quickEntry($demo1, ' + ');

        $this->assertProblem(422, 'quick_entry_invalid');
        self::assertSame([], $body['rejected']);
    }

    public function test_replayed_client_request_id_is_200_same_batch(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsMember();
        $requestId = BatchId::generate()->toString();

        $first = $this->quickEntry($demo1, '001*2', 'fr', $requestId);
        self::assertResponseStatusCodeSame(201);
        $replay = $this->quickEntry($demo1, '001*2', 'fr', strtoupper($requestId));

        self::assertResponseStatusCodeSame(200);
        self::assertSame($first, $replay);
        self::assertSame(2, $this->quantityOf($demo1, $this->printingOf($demo1, '001'), 'fr'));
        $this->client->request('GET', self::BATCHES);
        self::assertCount(1, $this->responseList());
    }

    public function test_a_text_that_is_not_a_string_is_422_invalid_text_and_nothing_is_recorded(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsMember();

        foreach ([12, null, ['001'], true] as $text) {
            $this->postJson(self::QUICK_ENTRIES, ['setId' => $demo1, 'language' => 'fr', 'text' => $text, 'clientRequestId' => BatchId::generate()->toString()]);

            self::assertResponseStatusCodeSame(422);
            self::assertSame(['field' => 'text', 'code' => 'invalid_text'], $this->firstViolation());
        }
        $this->postJson(self::QUICK_ENTRIES, ['setId' => $demo1, 'language' => 'fr', 'clientRequestId' => BatchId::generate()->toString()]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['field' => 'text', 'code' => 'invalid_text'], $this->firstViolation());
        $this->client->request('GET', self::BATCHES);
        self::assertSame([], $this->responseList());
    }

    public function test_replaying_the_id_of_an_adjustment_is_409_request_id_conflict(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsMember();
        $requestId = BatchId::generate()->toString();
        $this->adjust($this->printingOf($demo1, '001'), 1, 'fr', $requestId);
        self::assertResponseStatusCodeSame(201);

        $this->quickEntry($demo1, '002*3', 'fr', $requestId);

        $this->assertProblem(409, 'request_id_conflict');
        self::assertSame(0, $this->quantityOf($demo1, $this->printingOf($demo1, '002'), 'fr'));
        $this->client->request('GET', self::BATCHES);
        self::assertCount(1, $this->responseList());
    }

    public function test_a_replay_is_looked_up_before_the_request_is_validated(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsMember();
        $requestId = BatchId::generate()->toString();
        $first = $this->quickEntry($demo1, '001*2', 'fr', $requestId);

        // Whatever the retry now says, the answer is the batch recorded the first time.
        $replay = $this->quickEntry($demo1, 'zzz', 'xx', $requestId);

        self::assertResponseStatusCodeSame(200);
        self::assertSame($first, $replay);
    }

    public function test_quick_entry_on_an_unknown_set_is_404_and_too_long_is_422(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsMember();

        $this->quickEntry(BatchId::generate()->toString(), '001');
        $this->assertProblem(404, 'not_found');

        $this->quickEntry($demo1, str_repeat('a', 4001));
        $this->assertProblem(422, 'quick_entry_too_long');
    }

    public function test_quick_entry_with_malformed_identifiers_is_a_validation_error(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsMember();

        foreach (['not-a-uuid', ''] as $value) {
            $this->postJson(self::QUICK_ENTRIES, ['setId' => $value, 'language' => 'fr', 'text' => '001', 'clientRequestId' => BatchId::generate()->toString()]);
            self::assertResponseStatusCodeSame(422);
            self::assertSame(['field' => 'setId', 'code' => 'invalid_set_id'], $this->firstViolation());

            $this->postJson(self::QUICK_ENTRIES, ['setId' => $demo1, 'language' => 'fr', 'text' => '001', 'clientRequestId' => $value]);
            self::assertResponseStatusCodeSame(422);
            self::assertSame(['field' => 'clientRequestId', 'code' => 'invalid_client_request_id'], $this->firstViolation());
        }

        $this->postJson(self::QUICK_ENTRIES, ['setId' => $demo1, 'language' => 'fr', 'text' => '001']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['field' => 'clientRequestId', 'code' => 'invalid_client_request_id'], $this->firstViolation());
        self::assertSame([], $this->holdingsOf($demo1));
    }

    public function test_collection_write_rate_limit_returns_429(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsMember();
        // 117 of the 120 writes of the minute already spent (sending them would outlast the window here).
        $limiter = static::getContainer()->get('limiter.collection_write');
        self::assertTrue($limiter->create($this->currentUserId())->consume(117)->isAccepted());

        // Every write route takes from the budget, counted on every attempt (a rejected one too).
        $this->postJson(self::QUICK_ENTRIES, ['setId' => $demo1, 'clientRequestId' => 'x']);
        self::assertResponseStatusCodeSame(422);
        $this->postJson(self::ADJUSTMENTS, ['clientRequestId' => 'x']);
        self::assertResponseStatusCodeSame(422);
        $this->undo(BatchId::generate()->toString());
        self::assertResponseStatusCodeSame(404);

        $this->quickEntry($demo1, '001');
        $this->assertProblem(429, 'too_many_requests');
        self::assertResponseHasHeader('Retry-After');

        // Reading is not limited.
        $this->client->request('GET', self::BATCHES);
        self::assertResponseStatusCodeSame(200);
    }
}
