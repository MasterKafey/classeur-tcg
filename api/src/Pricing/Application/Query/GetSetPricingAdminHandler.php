<?php

declare(strict_types=1);

namespace App\Pricing\Application\Query;

use App\Catalog\Application\Query\GetSetPrintings;
use App\Catalog\Application\Query\GetSetSummaries;
use App\Catalog\Application\Query\PrintingView;
use App\Catalog\Application\Query\SetSummary;
use App\Catalog\Domain\Exception\SetNotFound;
use App\Pricing\Application\Port\PricingModules;
use App\Pricing\Domain\Port\MarketProductRepository;
use App\Pricing\Domain\Port\PriceMappingRepository;
use App\Pricing\Domain\Port\SetMarketLinkRepository;
use App\Pricing\Domain\PriceMapping;
use App\Shared\Application\QueryBus;
use App\Shared\Application\QueryHandler;

final readonly class GetSetPricingAdminHandler implements QueryHandler
{
    private const CANDIDATES = 5;

    public function __construct(
        private QueryBus $queries,
        private SetMarketLinkRepository $links,
        private PriceMappingRepository $mappings,
        private MarketProductRepository $products,
        private PricingModules $modules,
    ) {
    }

    /**
     * @throws SetNotFound
     */
    public function __invoke(GetSetPricingAdmin $query): SetPricingAdmin
    {
        /** @var list<SetSummary> $summaries */
        $summaries = $this->queries->ask(new GetSetSummaries([$query->setId]));
        $set = $summaries[0] ?? throw new SetNotFound();

        /** @var list<PrintingView> $printings */
        $printings = $this->queries->ask(new GetSetPrintings($set->id));
        usort($printings, static fn (PrintingView $a, PrintingView $b): int => [$a->number, $a->raritySortOrder, $a->printingId] <=> [$b->number, $b->raritySortOrder, $b->printingId]);

        $editions = array_map(strtolower(...), $this->modules->find($set->game)?->separateEditions() ?? []);
        /** @var array<string, list<PrintingView>> $groups edition ('' for the main group) => versions */
        $groups = array_fill_keys($editions, []);
        $groups[''] = [];
        foreach ($printings as $printing) {
            $finish = strtolower($printing->finish);
            $groups[\in_array($finish, $editions, true) ? $finish : ''][] = $printing;
        }

        $editionViews = [];
        foreach ($editions as $edition) {
            if ([] === $groups[$edition]) {
                continue;
            }
            $editionLink = $this->links->get($set->id, $edition);
            $editionViews[] = new EditionLinkView($edition, $editionLink?->expansionId(), $editionLink?->origin()->value, $this->candidates($set->game, $groups[$edition]));
        }

        $mappings = [];
        foreach ($this->mappings->ofSet($set->id) as $mapping) {
            $mappings[$mapping->printingId()] = $mapping;
        }
        $productNames = $this->products->namesOf($set->game, array_values(array_map(
            static fn (PriceMapping $mapping): int => $mapping->productId()->toInt(),
            $mappings,
        )));

        $link = $this->links->get($set->id);

        return new SetPricingAdmin(
            $link?->expansionId(),
            $link?->origin()->value,
            $this->candidates($set->game, $groups['']),
            array_map(static function (PrintingView $printing) use ($mappings, $productNames): PrintingMappingView {
                $mapping = $mappings[strtolower($printing->printingId)] ?? null;
                $english = $printing->cardNames['en'] ?? '';

                return new PrintingMappingView(
                    $printing->printingId,
                    $printing->number,
                    '' === $english ? null : $english,
                    $printing->rarityCode,
                    $printing->finish,
                    $mapping?->productId()->toInt(),
                    null === $mapping ? null : ($productNames[$mapping->productId()->toInt()] ?? null),
                    $mapping?->variant()->value,
                    $mapping?->origin()->value,
                );
            }, $printings),
            $editionViews,
        );
    }

    /**
     * The candidates of a group, from what the matcher is handed: the English name of each version that has one.
     *
     * @param list<PrintingView> $printings
     *
     * @return list<ExpansionCandidate>
     */
    private function candidates(string $game, array $printings): array
    {
        $names = [];
        $printingCount = 0;
        foreach ($printings as $printing) {
            $english = $printing->cardNames['en'] ?? '';
            if ('' !== $english) {
                $names[$english] = true;
                ++$printingCount;
            }
        }

        return array_map(
            static fn (array $candidate): ExpansionCandidate => new ExpansionCandidate($candidate['expansionId'], $candidate['matchedNames'], $candidate['productCount'], $candidate['sampleNames']),
            $this->products->expansionCandidates($game, array_map(strval(...), array_keys($names)), self::CANDIDATES, $printingCount),
        );
    }
}
