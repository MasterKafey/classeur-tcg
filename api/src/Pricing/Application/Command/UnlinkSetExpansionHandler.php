<?php

declare(strict_types=1);

namespace App\Pricing\Application\Command;

use App\Catalog\Application\Query\GetSetSummaries;
use App\Catalog\Application\Query\SetSummary;
use App\Catalog\Domain\Exception\SetNotFound;
use App\Pricing\Domain\Port\SetMarketLinkRepository;
use App\Shared\Application\AsyncCommandBus;
use App\Shared\Application\CommandHandler;
use App\Shared\Application\QueryBus;

/**
 * Gives the Cardmarket link of a set back to the heuristic: a manual link is removed, a heuristic one stays (it is
 * already the computed one). Either way the set is priced again.
 */
final readonly class UnlinkSetExpansionHandler implements CommandHandler
{
    public function __construct(
        private QueryBus $queries,
        private SetMarketLinkRepository $links,
        private AsyncCommandBus $asyncCommands,
    ) {
    }

    /**
     * @throws SetNotFound
     */
    public function __invoke(UnlinkSetExpansion $command): void
    {
        /** @var list<SetSummary> $summaries */
        $summaries = $this->queries->ask(new GetSetSummaries([$command->setId]));
        $set = $summaries[0] ?? throw new SetNotFound();

        if ($this->links->get($set->id)?->isManual() ?? false) {
            $this->links->remove($set->id);
        }
        $this->asyncCommands->dispatchAsync(new RefreshPrices($set->game, [$set->id]));
    }
}
