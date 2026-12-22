<?php

declare(strict_types=1);

namespace App\Tests\Unit\Collection\Application;

use App\Collection\Application\EventHandler\OnUserDeletedRemoveCollection;
use App\Collection\Domain\Batch;
use App\Collection\Domain\BatchKind;
use App\Collection\Domain\Holding;
use App\Collection\Domain\Language;
use App\Identity\Domain\Event\UserDeleted;
use App\Identity\Domain\UserId;
use App\Tests\Collection\CollectionCatalogFixture as Catalog;
use App\Tests\Collection\InMemory\InMemoryBatchRepository;
use App\Tests\Collection\InMemory\InMemoryHoldingRepository;
use App\Tests\Shared\ImmediateTransactionalSession;
use PHPUnit\Framework\TestCase;

final class OnUserDeletedRemoveCollectionTest extends TestCase
{
    public function test_user_deleted_removes_holdings_batches_movements_idempotently(): void
    {
        $deleted = UserId::generate();
        $other = UserId::generate();
        $holdings = new InMemoryHoldingRepository();
        $batches = new InMemoryBatchRepository();
        foreach ([$deleted, $other] as $user) {
            $holding = Holding::open($user->toString(), Catalog::P1_C, Language::French, Catalog::CARD_1, Catalog::SET, new \DateTimeImmutable());
            $holding->apply(2, new \DateTimeImmutable());
            $holdings->save($holding);
            $batch = Batch::open($user->toString(), BatchKind::Adjustment, Catalog::SET, null, new \DateTimeImmutable());
            $batch->record(Catalog::P1_C, Language::French, 2, 2);
            $batches->add($batch);
        }
        $transaction = new ImmediateTransactionalSession();
        $handler = new OnUserDeletedRemoveCollection($holdings, $batches, $transaction);
        $event = new UserDeleted($deleted, new \DateTimeImmutable());

        $handler($event);
        $handler($event);

        self::assertSame([], $holdings->allOf($deleted->toString()));
        self::assertSame([], $batches->allOf($deleted->toString()));
        self::assertCount(1, $holdings->allOf($other->toString()));
        self::assertCount(1, $batches->allOf($other->toString())[0]->movements());
        self::assertSame(['collection.holdings.'.$deleted->toString(), 'collection.holdings.'.$deleted->toString()], $transaction->locks);
    }
}
