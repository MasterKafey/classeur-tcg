<?php

declare(strict_types=1);

namespace App\Collection\Application\Command;

use App\Catalog\Application\Query\ParseQuickEntry;
use App\Catalog\Application\Query\QuickEntryResult;
use App\Catalog\Domain\Exception\QuickEntryTooLong;
use App\Catalog\Domain\Exception\SetNotFound;
use App\Collection\Application\CollectionLock;
use App\Collection\Application\Exception\QuickEntryInvalid;
use App\Collection\Domain\Batch;
use App\Collection\Domain\BatchKind;
use App\Collection\Domain\Exception\InvalidLanguage;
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
 * Reads the text again (Catalog), then adds every line as one movement of a single quick-entry batch, all or
 * nothing: one refused piece, or one quantity over the cap, and nothing is applied. Under the user's lock, a
 * client request identifier already recorded returns its batch and applies nothing.
 */
final readonly class RecordQuickEntryHandler implements CommandHandler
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
     * @throws RequestIdConflict    when the identifier was recorded by an adjustment
     * @throws InvalidLanguage
     * @throws SetNotFound
     * @throws QuickEntryTooLong
     * @throws QuickEntryInvalid
     * @throws QuantityLimitReached
     */
    public function __invoke(RecordQuickEntry $command): BatchRecorded
    {
        $userId = $command->userId;
        $setId = strtolower($command->setId);

        return $this->transaction->transactional(function () use ($command, $userId, $setId): BatchRecorded {
            // First: an identifier already recorded answers with its batch, whatever the retry carries.
            $replayed = $this->batches->byClientRequestId($userId, $command->clientRequestId);
            if (null !== $replayed) {
                $replayed->assertReplayableAs(BatchKind::QuickEntry);

                return new BatchRecorded($replayed->id(), true);
            }

            $language = Language::fromString($command->language);

            /** @var QuickEntryResult $parse */
            $parse = $this->queries->ask(new ParseQuickEntry($setId, $command->text));
            if ([] !== $parse->rejected || [] === $parse->lines) {
                throw new QuickEntryInvalid($parse->rejected);
            }

            $now = $this->clock->now();
            $holdings = $this->holdings->forUpdate(
                $userId,
                array_map(static fn (array $line): array => [$line['printingId'], $language], $parse->lines),
            );
            $batch = Batch::open($userId, BatchKind::QuickEntry, $setId, $command->clientRequestId, $now);
            foreach ($parse->lines as $line) {
                $key = Holding::keyOf($line['printingId'], $language);
                $holdings[$key] ??= Holding::open($userId, $line['printingId'], $language, $line['cardId'], $setId, $now);
                $applied = $holdings[$key]->apply($line['quantity'], $now);
                $batch->record($line['printingId'], $language, $line['quantity'], $applied);
            }

            $this->holdings->save(...$holdings);
            $this->batches->add($batch);

            return new BatchRecorded($batch->id(), false);
        }, CollectionLock::of($userId));
    }
}
