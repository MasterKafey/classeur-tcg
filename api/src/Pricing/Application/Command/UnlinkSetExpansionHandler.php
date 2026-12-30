<?php

declare(strict_types=1);

namespace App\Pricing\Application\Command;

use App\Catalog\Application\Query\GetSetSummaries;
use App\Catalog\Application\Query\SetSummary;
use App\Catalog\Domain\Exception\SetNotFound;
use App\Pricing\Application\Port\PricingModules;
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
        private PricingModules $modules,
    ) {
    }

    /**
     * @throws SetNotFound
     * @throws UnknownEdition when the edition is not declared by the pricing module of the set's game
     */
    public function __invoke(UnlinkSetExpansion $command): void
    {
        /** @var list<SetSummary> $summaries */
        $summaries = $this->queries->ask(new GetSetSummaries([$command->setId]));
        $set = $summaries[0] ?? throw new SetNotFound();
        $edition = null === $command->edition ? null : strtolower($command->edition);
        if (null !== $edition && !\in_array($edition, array_map(strtolower(...), $this->modules->find($set->game)?->separateEditions() ?? []), true)) {
            throw new UnknownEdition();
        }

        if ($this->links->get($set->id, $edition)?->isManual() ?? false) {
            $this->links->remove($set->id, $edition);
        }
        $this->asyncCommands->dispatchAsync(new RefreshPrices($set->game, [$set->id]));
    }
}
