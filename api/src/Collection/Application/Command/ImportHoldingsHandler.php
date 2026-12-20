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
use App\Collection\Domain\Exception\PrintingNotFound;
use App\Collection\Domain\Exception\QuantityLimitReached;
use App\Collection\Domain\Holding;
use App\Collection\Domain\Language;
use App\Collection\Domain\Port\BatchRepository;
use App\Collection\Domain\Port\HoldingRepository;
use App\Shared\Application\CommandHandler;
use App\Shared\Application\QueryBus;
use App\Shared\Application\TransactionalSession;
use App\Shared\Domain\Clock;

/**
 * Adds every line not imported yet as a positive movement of a single import batch (no set, no client request),
 * all or nothing: an invalid line, an unknown printing or a quantity over the cap, and nothing is applied. A
 * quantity is never overwritten: the copies are added to what the user already holds. Under the user's lock, a
 * line whose printing and language already have a movement in one of the user's import batches is skipped; when
 * every line is skipped (or there is none), no batch is created.
 */
final readonly class ImportHoldingsHandler implements CommandHandler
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
     * @throws InvalidDelta         for a quantity of 0 or below
     * @throws InvalidLanguage
     * @throws PrintingNotFound     for a printing Catalog does not know
     * @throws QuantityLimitReached
     */
    public function __invoke(ImportHoldings $command): ImportResult
    {
        $userId = $command->userId;
        $lines = [];
        foreach ($command->lines as $line) {
            if ($line['quantity'] <= 0) {
                throw new InvalidDelta();
            }
            $lines[] = [strtolower($line['printingId']), Language::fromString($line['language']), $line['quantity']];
        }

        return $this->transaction->transactional(function () use ($userId, $lines): ImportResult {
            $imported = $this->batches->importedQuantities($userId);
            $new = array_values(array_filter($lines, static fn (array $line): bool => !isset($imported[Holding::keyOf($line[0], $line[1])])));
            $skipped = \count($lines) - \count($new);
            if ([] === $new) {
                return new ImportResult(0, $skipped);
            }

            /** @var list<PrintingView> $views */
            $views = $this->queries->ask(new GetPrintings(array_values(array_unique(array_column($new, 0)))));
            $printings = [];
            foreach ($views as $view) {
                $printings[$view->printingId] = $view;
            }

            $now = $this->clock->now();
            $holdings = $this->holdings->forUpdate($userId, array_map(static fn (array $line): array => [$line[0], $line[1]], $new));
            $batch = Batch::open($userId, BatchKind::Import, null, null, $now);
            foreach ($new as [$printingId, $language, $quantity]) {
                $printing = $printings[$printingId] ?? throw new PrintingNotFound();
                $key = Holding::keyOf($printingId, $language);
                $holdings[$key] ??= Holding::open($userId, $printingId, $language, $printing->cardId, $printing->setId, $now);
                $applied = $holdings[$key]->apply($quantity, $now);
                $batch->record($printingId, $language, $quantity, $applied);
            }

            $this->holdings->save(...$holdings);
            $this->batches->add($batch);

            return new ImportResult(\count($new), $skipped);
        }, CollectionLock::of($userId));
    }
}
