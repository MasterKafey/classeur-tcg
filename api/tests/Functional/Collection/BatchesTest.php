<?php

declare(strict_types=1);

namespace App\Tests\Functional\Collection;

use App\Collection\Application\Command\ImportHoldings;
use App\Collection\Application\Command\ImportResult;
use App\Collection\Domain\BatchId;
use App\Shared\Application\CommandBus;

final class BatchesTest extends CollectionApiTestCase
{
    public function test_anonymous_gets_401_on_every_route(): void
    {
        $id = BatchId::generate()->toString();

        foreach ([
            ['POST', self::QUICK_ENTRIES],
            ['POST', self::ADJUSTMENTS],
            ['GET', self::BATCHES],
            ['POST', self::BATCHES.'/'.$id.'/undo'],
            ['GET', '/api/collection/sets/'.$id.'/holdings'],
            ['GET', '/api/collection/progress'],
        ] as [$method, $uri]) {
            $this->client->request($method, $uri, server: ['CONTENT_TYPE' => 'application/json'], content: '{}');
            $this->assertProblem(401, 'unauthenticated');
        }
    }

    public function test_undo_gives_back_what_was_applied_and_answers_the_undo_batch(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsMember();
        $common = $this->printingOf($demo1, '001');
        $added = $this->quickEntry($demo1, '001*3+005 ur');

        $undo = $this->undo(self::idOf($added));

        self::assertResponseStatusCodeSame(201);
        self::assertSame('undo', $undo['kind']);
        self::assertSame(['id' => $demo1, 'code' => 'DEMO1', 'name' => 'Demo Set: Mistwardens'], $undo['set']);
        self::assertSame(-4, $undo['totalApplied']);
        self::assertSame([], $this->holdingsOf($demo1));
        self::assertSame(0, $this->quantityOf($demo1, $common, 'fr'));

        $this->client->request('GET', self::BATCHES);
        $list = $this->responseList();
        self::assertCount(2, $list);
        self::assertIsArray($list[0]);
        self::assertIsArray($list[1]);
        self::assertSame(self::idOf($undo), $list[0]['id']);
        self::assertSame(self::idOf($added), $list[1]['id']);
        self::assertIsString($list[1]['undoneAt']);
    }

    public function test_undo_then_undo_again_is_409_batch_already_undone(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsMember();
        $added = $this->quickEntry($demo1, '001*2');
        $this->undo(self::idOf($added));
        self::assertResponseStatusCodeSame(201);
        $this->quickEntry($demo1, '001');

        $this->undo(self::idOf($added));

        $this->assertProblem(409, 'batch_already_undone');
        self::assertSame(1, $this->quantityOf($demo1, $this->printingOf($demo1, '001'), 'fr'));
    }

    public function test_undo_of_undo_batch_is_409_batch_not_undoable(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsMember();
        $undo = $this->undo(self::idOf($this->quickEntry($demo1, '001*2')));

        $this->undo(self::idOf($undo));

        $this->assertProblem(409, 'batch_not_undoable');
        self::assertSame([], $this->holdingsOf($demo1));
    }

    public function test_undo_of_import_batch_is_409_batch_not_undoable(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsMember();
        $printing = $this->printingOf($demo1, '001');
        $this->quickEntry($demo1, '001*5');
        $bus = static::getContainer()->get(CommandBus::class);
        $lines = [['printingId' => $printing, 'language' => 'fr', 'quantity' => 3]];
        $result = $bus->dispatch(new ImportHoldings($this->currentUserId(), $lines));
        self::assertInstanceOf(ImportResult::class, $result);
        self::assertSame(1, $result->imported);
        self::assertSame(8, $this->quantityOf($demo1, $printing, 'fr'));

        $this->client->request('GET', self::BATCHES);
        $list = $this->responseList();
        self::assertCount(2, $list);
        self::assertIsArray($list[0]);
        self::assertSame('import', $list[0]['kind']);
        self::assertNull($list[0]['set']);
        self::assertSame(3, $list[0]['totalApplied']);

        self::assertIsString($list[0]['id']);
        $this->undo($list[0]['id']);

        $this->assertProblem(409, 'batch_not_undoable');
        $replayed = $bus->dispatch(new ImportHoldings($this->currentUserId(), $lines));
        self::assertInstanceOf(ImportResult::class, $replayed);
        self::assertSame([0, 1], [$replayed->imported, $replayed->skippedAlreadyImported]);
        self::assertSame(8, $this->quantityOf($demo1, $printing, 'fr'));
    }

    public function test_other_users_batch_is_404(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->registerAndConfirm('autre@exemple.fr');
        $this->login('autre@exemple.fr');
        $theirs = self::idOf($this->quickEntry($demo1, '001*2'));
        $this->postJson('/api/auth/logout');
        $this->loginAsMember();

        foreach ([$theirs, BatchId::generate()->toString(), 'not-a-uuid'] as $id) {
            $this->undo($id);
            $this->assertProblem(404, 'not_found');
        }
        $this->client->request('GET', self::BATCHES);
        self::assertSame([], $this->responseList());

        $this->postJson('/api/auth/logout');
        $this->login('autre@exemple.fr');
        self::assertSame(2, $this->quantityOf($demo1, $this->printingOf($demo1, '001'), 'fr'));
    }

    public function test_batches_list_newest_first_with_limit_bounds(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsMember();
        $ids = [];
        foreach (['001', '002', '003'] as $text) {
            $ids[] = self::idOf($this->quickEntry($demo1, $text));
        }

        $this->client->request('GET', self::BATCHES);
        self::assertResponseStatusCodeSame(200);
        $ids = array_reverse($ids);
        self::assertSame($ids, $this->listedIds());

        $this->client->request('GET', self::BATCHES.'?limit=2');
        self::assertResponseStatusCodeSame(200);
        self::assertSame(\array_slice($ids, 0, 2), $this->listedIds());

        $this->client->request('GET', self::BATCHES.'?limit=50');
        self::assertResponseStatusCodeSame(200);

        foreach (['0', '51', '-1', 'abc', '2.5', ''] as $limit) {
            $this->client->request('GET', self::BATCHES.'?limit='.$limit);
            self::assertResponseStatusCodeSame(422, 'limit='.$limit);
            self::assertSame(['field' => 'limit', 'code' => 'invalid_limit'], $this->firstViolation());
        }
    }

    public function test_batches_list_defaults_to_20(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsMember();
        $common = $this->printingOf($demo1, '001');
        for ($i = 1; $i <= 21; ++$i) {
            $this->adjust($common, 1);
            self::assertResponseStatusCodeSame(201);
        }

        $this->client->request('GET', self::BATCHES);

        self::assertCount(20, $this->responseList());
    }

    /**
     * @return list<mixed>
     */
    private function listedIds(): array
    {
        return array_map(static fn (mixed $batch): mixed => \is_array($batch) ? $batch['id'] : null, $this->responseList());
    }
}
