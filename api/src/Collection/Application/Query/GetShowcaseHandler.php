<?php

declare(strict_types=1);

namespace App\Collection\Application\Query;

use App\Catalog\Application\Query\GetPrintingDisplays;
use App\Catalog\Application\Query\PrintingDisplayView;
use App\Collection\Domain\Port\HoldingRepository;
use App\Pricing\Application\Query\GetLatestPrices;
use App\Pricing\Application\Query\PriceView;
use App\Shared\Application\QueryBus;
use App\Shared\Application\QueryHandler;

/**
 * The three best cards of the user, each shown by its best printing. A printing counts when the user holds it
 * (languages added) and an image of it, or of its card, is stored. Best first: a printing with a price before
 * one without, then the dearer, then the rarer, then the lower card number.
 */
final readonly class GetShowcaseHandler implements QueryHandler
{
    private const MAX_CARDS = 3;

    public function __construct(
        private HoldingRepository $holdings,
        private QueryBus $queries,
    ) {
    }

    /**
     * @return list<ShowcaseCardView>
     */
    public function __invoke(GetShowcase $query): array
    {
        $held = $this->holdings->quantitiesByPrinting($query->userId, null);
        $ids = array_keys(array_filter($held, static fn (array $holding): bool => $holding['quantity'] > 0));
        if ([] === $ids) {
            return [];
        }

        /** @var array<string, PrintingDisplayView> $displays */
        $displays = $this->queries->ask(new GetPrintingDisplays($ids));
        /** @var array<string, PriceView> $prices */
        $prices = $this->queries->ask(new GetLatestPrices($ids));

        $candidates = [];
        foreach ($ids as $id) {
            $display = $displays[$id] ?? null;
            if (null === $display || null === $display->imageKey) {
                continue;
            }
            $candidates[] = ['display' => $display, 'price' => ($prices[$id] ?? null)?->reference];
        }
        usort($candidates, self::compare(...));

        $views = [];
        $seen = [];
        foreach ($candidates as $candidate) {
            $display = $candidate['display'];
            \assert(null !== $display->imageKey);
            if (isset($seen[$display->cardId])) {
                continue;
            }
            $seen[$display->cardId] = true;
            $views[] = new ShowcaseCardView(
                $display->printingId,
                $display->setId,
                $display->setCode,
                $display->setName,
                $display->number,
                $display->names,
                $display->rarity,
                $display->imageKey,
                $candidate['price'],
            );
            if (self::MAX_CARDS === \count($views)) {
                break;
            }
        }

        return $views;
    }

    /**
     * @param array{display: PrintingDisplayView, price: ?int} $a
     * @param array{display: PrintingDisplayView, price: ?int} $b
     */
    private static function compare(array $a, array $b): int
    {
        return [null === $a['price'], -($a['price'] ?? 0), -$a['display']->raritySortOrder]
                <=> [null === $b['price'], -($b['price'] ?? 0), -$b['display']->raritySortOrder]
            ?: strnatcmp($a['display']->number, $b['display']->number)
            ?: strcmp($a['display']->printingId, $b['display']->printingId);
    }
}
