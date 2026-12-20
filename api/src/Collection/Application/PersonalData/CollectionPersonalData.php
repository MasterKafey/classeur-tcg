<?php

declare(strict_types=1);

namespace App\Collection\Application\PersonalData;

use App\Catalog\Application\Query\GetPrintings;
use App\Catalog\Application\Query\GetSetSummaries;
use App\Catalog\Application\Query\PrintingView;
use App\Catalog\Application\Query\SetSummary;
use App\Collection\Domain\FollowedSet;
use App\Collection\Domain\Holding;
use App\Collection\Domain\Port\BatchRepository;
use App\Collection\Domain\Port\FollowedSetRepository;
use App\Collection\Domain\Port\HoldingRepository;
use App\Shared\Application\PersonalData\PersonalDataContributor;
use App\Shared\Application\QueryBus;

/**
 * The followed sets, the holdings above 0 and every movement, described with the catalogue (set code, number,
 * rarity). Holdings and movements are sorted by set code then number; the movements of one card stay in the
 * order they happened. Catalog never deletes a printing: one it does not describe is a logic error.
 */
final readonly class CollectionPersonalData implements PersonalDataContributor
{
    public function __construct(
        private FollowedSetRepository $followed,
        private HoldingRepository $holdings,
        private BatchRepository $batches,
        private QueryBus $queries,
    ) {
    }

    public function key(): string
    {
        return 'collection';
    }

    public function export(string $userId): array
    {
        $holdings = $this->holdings->allOf($userId);
        $movements = [];
        foreach ($this->batches->allOf($userId) as $batch) {
            foreach ($batch->movements() as $movement) {
                $movements[] = [$batch, $movement];
            }
        }

        $printingIds = array_values(array_unique(array_merge(
            array_map(static fn (Holding $holding): string => $holding->printingId(), $holdings),
            array_map(static fn (array $entry): string => $entry[1]->printingId(), $movements),
        )));
        /** @var list<PrintingView> $views */
        $views = [] === $printingIds ? [] : $this->queries->ask(new GetPrintings($printingIds));
        $printings = [];
        foreach ($views as $view) {
            $printings[$view->printingId] = $view;
        }

        $exportedHoldings = [];
        foreach ($holdings as $holding) {
            $printing = $printings[$holding->printingId()] ?? throw self::undescribed($holding->printingId());
            $exportedHoldings[] = [
                'game' => $printing->game,
                'setCode' => $printing->setCode,
                'number' => $printing->number,
                'rarity' => $printing->rarityCode,
                'finish' => $printing->finish,
                'language' => $holding->language()->value,
                'quantity' => $holding->quantity(),
            ];
        }
        usort($exportedHoldings, static fn (array $a, array $b): int => [$a['setCode'], $a['number'], $a['rarity'], $a['finish'], $a['language']]
            <=> [$b['setCode'], $b['number'], $b['rarity'], $b['finish'], $b['language']]);

        $exportedMovements = [];
        foreach ($movements as [$batch, $movement]) {
            $printing = $printings[$movement->printingId()] ?? throw self::undescribed($movement->printingId());
            $exportedMovements[] = [
                'batchId' => $batch->id()->toString(),
                'kind' => $batch->kind()->value,
                'at' => $movement->at()->format(\DATE_ATOM),
                'setCode' => $printing->setCode,
                'number' => $printing->number,
                'rarity' => $printing->rarityCode,
                'language' => $movement->language()->value,
                'requestedDelta' => $movement->requestedDelta(),
                'appliedDelta' => $movement->appliedDelta(),
            ];
        }
        // A stable sort: within one card, the movements keep the order of the batches (oldest first).
        usort($exportedMovements, static fn (array $a, array $b): int => [$a['setCode'], $a['number']] <=> [$b['setCode'], $b['number']]);

        return [
            'followedSets' => $this->followedSets($userId),
            'holdings' => $exportedHoldings,
            'movements' => $exportedMovements,
        ];
    }

    private static function undescribed(string $printingId): \LogicException
    {
        return new \LogicException(\sprintf('The catalogue does not describe the printing %s.', $printingId));
    }

    /**
     * @return list<array{game: string, code: string, name: string}>
     */
    private function followedsets(string $userId): array
    {
        $followed = $this->followed->listForUser($userId);
        /** @var list<SetSummary> $summaries */
        $summaries = [] === $followed
            ? []
            : $this->queries->ask(new GetSetSummaries(array_map(static fn (FollowedSet $set): string => $set->setId(), $followed)));
        // The same order as the list of followed sets: name (case-insensitive), then code.
        usort($summaries, static fn (SetSummary $a, SetSummary $b): int => [mb_strtolower($a->name), $a->code] <=> [mb_strtolower($b->name), $b->code]);

        return array_map(
            static fn (SetSummary $summary): array => ['game' => $summary->game, 'code' => $summary->code, 'name' => $summary->name],
            $summaries,
        );
    }
}
