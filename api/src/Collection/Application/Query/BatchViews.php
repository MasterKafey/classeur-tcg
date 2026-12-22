<?php

declare(strict_types=1);

namespace App\Collection\Application\Query;

use App\Catalog\Application\Query\GetPrintings;
use App\Catalog\Application\Query\GetSetSummaries;
use App\Catalog\Application\Query\PrintingView;
use App\Catalog\Application\Query\SetSummary;
use App\Collection\Domain\Batch;
use App\Collection\Domain\Movement;
use App\Shared\Application\QueryBus;

/**
 * Describes batches with the catalogue, in two queries whatever their number (printings, then sets).
 * Catalog never deletes a printing nor a set: one it does not describe is a logic error.
 */
final readonly class BatchViews
{
    public function __construct(private QueryBus $queries)
    {
    }

    /**
     * @param list<Batch> $batches
     *
     * @return list<BatchView> in the same order
     */
    public function of(array $batches): array
    {
        if ([] === $batches) {
            return [];
        }

        $printings = $this->printings($batches);
        $sets = $this->sets($batches);

        return array_map(static function (Batch $batch) use ($printings, $sets): BatchView {
            $movements = array_map(static function (Movement $movement) use ($printings): array {
                $printing = $printings[$movement->printingId()]
                    ?? throw new \LogicException(\sprintf('The catalogue does not describe the printing %s.', $movement->printingId()));

                return [
                    'printingId' => $movement->printingId(),
                    'number' => $printing->number,
                    'rarityShortLabel' => $printing->rarityShortLabel,
                    'rarityCode' => $printing->rarityCode,
                    'finish' => $printing->finish,
                    'language' => $movement->language()->value,
                    'requestedDelta' => $movement->requestedDelta(),
                    'appliedDelta' => $movement->appliedDelta(),
                ];
            }, $batch->movements());
            $setId = $batch->setId();
            $set = null === $setId ? null : $sets[$setId] ?? throw new \LogicException(\sprintf('The catalogue does not describe the set %s.', $setId));

            return new BatchView(
                $batch->id()->toString(),
                $batch->kind()->value,
                $batch->createdAt()->format(\DATE_ATOM),
                $batch->undoneAt()?->format(\DATE_ATOM),
                null === $set ? null : ['id' => $set->id, 'code' => $set->code, 'name' => $set->name],
                array_sum(array_map(static fn (Movement $movement): int => $movement->appliedDelta(), $batch->movements())),
                $movements,
            );
        }, $batches);
    }

    /**
     * @param list<Batch> $batches
     *
     * @return array<string, PrintingView> by printing id
     */
    private function printings(array $batches): array
    {
        $ids = [];
        foreach ($batches as $batch) {
            foreach ($batch->movements() as $movement) {
                $ids[$movement->printingId()] = true;
            }
        }
        if ([] === $ids) {
            return [];
        }

        /** @var list<PrintingView> $views */
        $views = $this->queries->ask(new GetPrintings(array_keys($ids)));
        $printings = [];
        foreach ($views as $view) {
            $printings[$view->printingId] = $view;
        }

        return $printings;
    }

    /**
     * @param list<Batch> $batches
     *
     * @return array<string, SetSummary> by set id
     */
    private function sets(array $batches): array
    {
        $ids = [];
        foreach ($batches as $batch) {
            if (null !== $batch->setId()) {
                $ids[$batch->setId()] = true;
            }
        }
        if ([] === $ids) {
            return [];
        }

        /** @var list<SetSummary> $summaries */
        $summaries = $this->queries->ask(new GetSetSummaries(array_keys($ids)));
        $sets = [];
        foreach ($summaries as $summary) {
            $sets[$summary->id] = $summary;
        }

        return $sets;
    }
}
