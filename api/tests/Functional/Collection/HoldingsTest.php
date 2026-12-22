<?php

declare(strict_types=1);

namespace App\Tests\Functional\Collection;

use App\Collection\Domain\BatchId;
use App\Identity\Domain\Event\UserDeleted;
use Doctrine\DBAL\Connection;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

final class HoldingsTest extends CollectionApiTestCase
{
    public function test_holdings_of_set_only_positive_and_only_mine(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->registerAndConfirm('autre@exemple.fr');
        $this->login('autre@exemple.fr');
        $this->quickEntry($demo1, '002*5');
        $this->postJson('/api/auth/logout');
        $this->loginAsMember();
        $common = $this->printingOf($demo1, '001');
        $rare = $this->printingOf($demo1, '003');
        $this->quickEntry($demo1, '001*2+003', 'fr');
        $this->quickEntry($demo1, '001', 'en');
        $this->adjust($rare, -1, 'fr');

        $holdings = $this->holdingsOf(strtoupper($demo1));

        usort($holdings, static fn (array $a, array $b): int => [$a['printingId'], $a['language']] <=> [$b['printingId'], $b['language']]);
        self::assertSame([
            ['printingId' => $common, 'language' => 'en', 'quantity' => 1],
            ['printingId' => $common, 'language' => 'fr', 'quantity' => 2],
        ], $holdings);
    }

    public function test_holdings_of_a_set_that_is_not_followed_or_unknown(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsMember();
        $this->quickEntry($demo1, '001');

        self::assertCount(1, $this->holdingsOf($demo1), 'DEMO1 is not followed');
        self::assertSame([], $this->holdingsOf(BatchId::generate()->toString()));

        $this->client->request('GET', '/api/collection/sets/not-a-uuid/holdings');
        $this->assertProblem(404, 'not_found');
    }

    public function test_export_contains_holdings_and_movements(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsMember();
        $added = $this->quickEntry($demo1, '005 ur*2', 'en');
        $this->adjust($this->printingOf($demo1, '001'), -1, 'fr');
        $this->assertProblem(409, 'nothing_to_remove');

        $this->client->request('GET', '/api/me/export');

        self::assertResponseStatusCodeSame(200);
        $collection = $this->responseJson()['collection'] ?? null;
        self::assertIsArray($collection);
        self::assertSame([
            ['game' => 'yugioh', 'setCode' => 'DEMO1', 'number' => '005', 'rarity' => 'UR', 'finish' => 'normal', 'language' => 'en', 'quantity' => 2],
        ], $collection['holdings']);
        self::assertIsArray($collection['movements']);
        self::assertCount(1, $collection['movements']);
        self::assertIsArray($collection['movements'][0]);
        self::assertSame(
            ['batchId' => self::idOf($added), 'kind' => 'quick_entry', 'setCode' => 'DEMO1', 'number' => '005', 'rarity' => 'UR', 'language' => 'en', 'requestedDelta' => 2, 'appliedDelta' => 2],
            array_diff_key($collection['movements'][0], ['at' => true]),
        );
    }

    public function test_deleting_the_account_clears_the_collection(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->registerAndConfirm('autre@exemple.fr');
        $this->login('autre@exemple.fr');
        $this->quickEntry($demo1, '002');
        $this->postJson('/api/auth/logout');
        $this->loginAsMember();
        $userId = $this->currentUserId();
        $added = $this->quickEntry($demo1, '001*2+005 ur');
        $this->undo(self::idOf($added));
        $this->quickEntry($demo1, '003');
        self::assertSame([3, 3, 5], $this->collectionRows($userId));

        $this->postJson('/api/me/delete', ['currentPassword' => self::PASSWORD]);
        self::assertResponseStatusCodeSame(204);

        // The event waits in the asynchronous transport of the request's kernel: deliver it as the worker would.
        $transport = static::getContainer()->get('messenger.transport.async');
        self::assertInstanceOf(InMemoryTransport::class, $transport);
        $bus = static::getContainer()->get('event.bus');
        $delivered = 0;
        foreach ($transport->getSent() as $envelope) {
            if ($envelope->getMessage() instanceof UserDeleted) {
                $bus->dispatch($envelope->with(new ReceivedStamp('async')));
                ++$delivered;
            }
        }
        self::assertSame(1, $delivered);

        self::assertSame([0, 0, 0], $this->collectionRows($userId));
        $this->login('autre@exemple.fr');
        self::assertCount(1, $this->holdingsOf($demo1), 'the other user keeps their collection');
    }

    /**
     * @return list<int> holdings, batches, movements of the user
     */
    private function collectionRows(string $userId): array
    {
        $connection = static::getContainer()->get('doctrine')->getConnection();
        self::assertInstanceOf(Connection::class, $connection);

        return array_map(static function (string $table) use ($connection, $userId): int {
            $count = $connection->fetchOne('SELECT CAST(COUNT(*) AS integer) FROM '.$table.' WHERE user_id = :user', ['user' => $userId]);
            self::assertIsInt($count);

            return $count;
        }, ['collection_holding', 'collection_batch', 'collection_movement']);
    }
}
