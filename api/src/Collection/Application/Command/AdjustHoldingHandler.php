<?php

declare(strict_types=1);

namespace App\Collection\Application\Command;

use App\Catalog\Application\Query\GetPrintings;
use App\Catalog\Application\Query\PrintingView;
use App\Collection\Application\CollectionLock;
use App\Collection\Domain\Batch;
use App\Collection\Domain\BatchKind;
use App\Collection\Domain\Exception\InvalidDelta;
use App\Collection\Domain\Exception\InvalidLanguage;
use App\Collection\Domain\Exception\NothingToRemove;
use App\Collection\Domain\Exception\PrintingNotFound;
use App\Collection\Domain\Exception\QuantityLimitReached;
use App\Collection\Domain\Exception\RequestIdConflict;
use App\Collection\Domain\Holding;
use App\Collection\Domain\Language;
use App\Collection\Domain\Port\BatchRepository;
use App\Collection\Domain\Port\HoldingRepository;
use App\Shared\Application\CommandHandler;
use App\Shared\Application\QueryBus;
use App\Shared\Application\TransactionalSession;
use App\Shared\Domain\Clock;

/**
 * Adds or removes copies of one printing in an adjustment batch of the printing's set. A removal stops at 0 and
 * records the delta actually applied; a removal that would apply nothing creates no batch. Under the user's
 * lock, a client request identifier already recorded returns its batch and applies nothing (before the command
 * is validated); one recorded by a quick entry is a conflict.
 */
final readonly class AdjustHoldingHandler implements CommandHandler
{
    public function __construct(
        private HoldingRepository $holdings,
        private BatchRepository $batches,
        private QueryBus $queries,
        private TransactionalSession $transaction,
        private Clock $clock,
    ) {
    }

    /**
     * @throws InvalidDelta         for 0 or a delta beyond ±999
     * @throws RequestIdConflict    when the identifier was recorded by a quick entry
     * @throws InvalidLanguage
     * @throws PrintingNotFound
     * @throws NothingToRemove      when removing from a quantity of 0
     * @throws QuantityLimitReached
     */
    public function __invoke(AdjustHolding $command): BatchRecorded
    {
        $userId = $command->userId;
        $printingId = strtolower($command->printingId);

        return $this->transaction->transactional(function () use ($command, $userId, $printingId): BatchRecorded {
            // First: an identifier already recorded answers with its batch, whatever the retry carries.
            $replayed = $this->batches->byClientRequestId($userId, $command->clientRequestId);
            if (null !== $replayed) {
                $replayed->assertReplayableAs(BatchKind::Adjustment);

                return new BatchRecorded($replayed->id(), true);
            }

            if (0 === $command->delta || abs($command->delta) > AdjustHolding::MAX_DELTA) {
                throw new InvalidDelta();
            }
            $language = Language::fromString($command->language);

            /** @var list<PrintingView> $printings */
            $printings = $this->queries->ask(new GetPrintings([$printingId]));
            $printing = $printings[0] ?? throw new PrintingNotFound();

            $now = $this->clock->now();
            $holding = $this->holdings->forUpdate($userId, [[$printingId, $language]])[Holding::keyOf($printingId, $language)] ?? null;
            // A removal from a holding that does not exist yet applies nothing: the new holding is never saved.
            $holding ??= Holding::open($userId, $printingId, $language, $printing->cardId, $printing->setId, $now);
            $applied = $holding->apply($command->delta, $now);
            if (0 === $applied) {
                throw new NothingToRemove();
            }

            $batch = Batch::open($userId, BatchKind::Adjustment, $printing->setId, $command->clientRequestId, $now);
            $batch->record($printingId, $language, $command->delta, $applied);
            $this->holdings->save($holding);
            $this->batches->add($batch);

            return new BatchRecorded($batch->id(), false);
        }, CollectionLock::of($userId));
    }
}
