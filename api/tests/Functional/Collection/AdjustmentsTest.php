<?php

declare(strict_types=1);

namespace App\Tests\Functional\Collection;

use App\Collection\Domain\BatchId;
use App\Collection\Domain\Holding;
use App\Collection\Domain\Language;
use App\Collection\Domain\Port\HoldingRepository;

final class AdjustmentsTest extends CollectionApiTestCase
{
    public function test_adjustment_adds_and_removes_copies_in_adjustment_batches(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsMember();
        $ultra = $this->printingOf($demo1, '005 ur');

        $added = $this->adjust(strtoupper($ultra), 3, 'de');
        self::assertResponseStatusCodeSame(201);
        self::assertSame('adjustment', $added['kind']);
        self::assertSame(['id' => $demo1, 'code' => 'DEMO1', 'name' => 'Demo Set: Mistwardens'], $added['set']);
        self::assertSame(3, $added['totalApplied']);
        self::assertIsArray($added['movements']);
        self::assertSame([[
            'printingId' => $ultra,
            'number' => '005',
            'rarityShortLabel' => 'UR',
            'rarityCode' => 'UR',
            'finish' => 'normal',
            'language' => 'de',
            'requestedDelta' => 3,
            'appliedDelta' => 3,
        ]], $added['movements']);

        // Removing more than is held stops at 0 and records what was applied.
        $removed = $this->adjust($ultra, -5, 'de');
        self::assertResponseStatusCodeSame(201);
        self::assertSame(-3, $removed['totalApplied']);
        self::assertSame(0, $this->quantityOf($demo1, $ultra, 'de'));
    }

    public function test_adjustment_on_zero_is_409_nothing_to_remove(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsMember();
        $common = $this->printingOf($demo1, '001');

        $this->adjust($common, -1);

        $this->assertProblem(409, 'nothing_to_remove');
        $this->client->request('GET', self::BATCHES);
        self::assertSame([], $this->responseList());
    }

    public function test_replayed_adjustment_is_200_same_batch(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsMember();
        $common = $this->printingOf($demo1, '001');
        $requestId = BatchId::generate()->toString();

        $first = $this->adjust($common, 1, 'fr', $requestId);
        self::assertResponseStatusCodeSame(201);
        $replay = $this->adjust($common, 1, 'fr', $requestId);

        self::assertResponseStatusCodeSame(200);
        self::assertSame($first, $replay);
        self::assertSame(1, $this->quantityOf($demo1, $common, 'fr'));
    }

    public function test_replaying_the_id_of_a_quick_entry_is_409_request_id_conflict(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsMember();
        $common = $this->printingOf($demo1, '001');
        $requestId = BatchId::generate()->toString();
        $this->quickEntry($demo1, '001*2', 'fr', $requestId);
        self::assertResponseStatusCodeSame(201);

        $this->adjust($common, 5, 'fr', $requestId);

        $this->assertProblem(409, 'request_id_conflict');
        self::assertSame(2, $this->quantityOf($demo1, $common, 'fr'));
    }

    public function test_a_replay_is_looked_up_before_the_request_is_validated(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsMember();
        $common = $this->printingOf($demo1, '001');
        $requestId = BatchId::generate()->toString();
        $first = $this->adjust($common, 1, 'fr', $requestId);

        // A null delta and an unknown language would be refused, but the request was already recorded.
        $replay = $this->adjust($common, 0, 'xx', $requestId);

        self::assertResponseStatusCodeSame(200);
        self::assertSame($first, $replay);
    }

    public function test_adjustment_of_an_unknown_printing_is_404(): void
    {
        $this->loadDemoSets();
        $this->loginAsMember();

        $this->adjust(BatchId::generate()->toString(), 1);

        $this->assertProblem(404, 'not_found');
    }

    public function test_invalid_language_or_delta_is_422(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsMember();
        $common = $this->printingOf($demo1, '001');

        foreach (['jp', '', 'FR '] as $language) {
            $this->adjust($common, 1, $language);
            self::assertResponseStatusCodeSame(422);
            self::assertSame(['field' => 'language', 'code' => 'invalid_language'], $this->firstViolation());

            $this->quickEntry($demo1, '001', $language);
            self::assertResponseStatusCodeSame(422);
            self::assertSame(['field' => 'language', 'code' => 'invalid_language'], $this->firstViolation());
        }

        foreach ([0, 1000, -1000, '1', 1.5, null] as $delta) {
            $this->postJson(self::ADJUSTMENTS, ['printingId' => $common, 'language' => 'fr', 'delta' => $delta, 'clientRequestId' => BatchId::generate()->toString()]);
            self::assertResponseStatusCodeSame(422);
            self::assertSame(['field' => 'delta', 'code' => 'invalid_delta'], $this->firstViolation());
        }

        $this->postJson(self::ADJUSTMENTS, ['printingId' => 'not-a-uuid', 'language' => 'fr', 'delta' => 1, 'clientRequestId' => BatchId::generate()->toString()]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['field' => 'printingId', 'code' => 'invalid_printing_id'], $this->firstViolation());

        $this->postJson(self::ADJUSTMENTS, ['printingId' => $common, 'language' => 'fr', 'delta' => 1, 'clientRequestId' => 'nope']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['field' => 'clientRequestId', 'code' => 'invalid_client_request_id'], $this->firstViolation());

        self::assertSame([], $this->holdingsOf($demo1));
    }

    public function test_quantity_beyond_the_cap_is_422_quantity_limit_reached(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsMember();
        $common = $this->printingOf($demo1, '001');
        $holding = Holding::open($this->currentUserId(), $common, Language::French, BatchId::generate()->toString(), $demo1, new \DateTimeImmutable());
        $holding->apply(Holding::MAX_QUANTITY, new \DateTimeImmutable());
        static::getContainer()->get(HoldingRepository::class)->save($holding);

        $this->adjust($common, 1);
        $this->assertProblem(422, 'quantity_limit_reached');

        $this->quickEntry($demo1, '001');
        $this->assertProblem(422, 'quantity_limit_reached');

        self::assertSame(Holding::MAX_QUANTITY, $this->quantityOf($demo1, $common, 'fr'));
    }
}
