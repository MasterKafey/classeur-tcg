<?php

declare(strict_types=1);

namespace App\Tests\Collection;

use App\Catalog\Application\Query\GetPrintings;
use App\Catalog\Application\Query\GetSetCardCounts;
use App\Catalog\Application\Query\GetSetSummaries;
use App\Catalog\Application\Query\ParseQuickEntry;
use App\Catalog\Application\Query\PrintingView;
use App\Catalog\Application\Query\QuickEntryResult;
use App\Catalog\Application\Query\SetSummary;
use App\Catalog\Domain\Exception\SetNotFound;
use App\Shared\Application\QueryBus;

/**
 * Answers the Catalog queries the Collection application uses, from a fixed catalogue:
 * - GetPrintings: the known printings, in the order asked, unknown ids ignored;
 * - GetSetSummaries: the known summaries, in the order asked, unknown ids ignored;
 * - GetSetCardCounts: the registered count of each set asked, 0 otherwise;
 * - ParseQuickEntry: the result registered for the set and the text, SetNotFound for an unknown set.
 * Every query asked is kept in $asked.
 */
final class StubCatalogQueryBus implements QueryBus
{
    /** @var list<object> */
    public array $asked = [];

    /** @var array<string, PrintingView> by printing id */
    private array $printings = [];

    /** @var array<string, array<string, QuickEntryResult>> set id, then text */
    private array $parses = [];

    /** @var array<string, SetSummary> by set id */
    private array $summaries = [];

    /** @var array<string, int> by set id */
    private array $cardCounts = [];

    public function addSummary(SetSummary $summary): void
    {
        $this->summaries[$summary->id] = $summary;
    }

    public function addPrinting(PrintingView $printing): void
    {
        $this->printings[$printing->printingId] = $printing;
    }

    public function addSet(string $setId): void
    {
        $this->parses[$setId] ??= [];
    }

    public function setCardCount(string $setId, int $count): void
    {
        $this->cardCounts[$setId] = $count;
    }

    public function willParse(string $setId, string $text, QuickEntryResult $result): void
    {
        $this->parses[$setId][$text] = $result;
    }

    public function ask(object $query): mixed
    {
        $this->asked[] = $query;

        if ($query instanceof GetPrintings) {
            $found = [];
            foreach ($query->printingIds as $id) {
                if (isset($this->printings[$id])) {
                    $found[$id] = $this->printings[$id];
                }
            }

            return array_values($found);
        }

        if ($query instanceof GetSetSummaries) {
            return array_values(array_filter(array_map(fn (string $id): ?SetSummary => $this->summaries[$id] ?? null, $query->setIds)));
        }

        if ($query instanceof GetSetCardCounts) {
            $counts = [];
            foreach ($query->setIds as $id) {
                $counts[$id] = $this->cardCounts[$id] ?? 0;
            }

            return $counts;
        }

        \assert($query instanceof ParseQuickEntry);
        if (!isset($this->parses[$query->setId])) {
            throw new SetNotFound();
        }

        return $this->parses[$query->setId][$query->text] ?? new QuickEntryResult([], [['token' => $query->text, 'reason' => 'unknown_number']]);
    }
}
