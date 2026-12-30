<?php

declare(strict_types=1);

namespace App\Pricing\Application\Command;

use App\Catalog\Application\Query\GetSetSummaries;
use App\Catalog\Application\Query\SetSummary;
use App\Catalog\Domain\Exception\SetNotFound;
use App\Pricing\Application\Port\PricingModules;
use App\Pricing\Domain\Port\SetMarketLinkRepository;
use App\Pricing\Domain\SetMarketLink;
use App\Shared\Application\AsyncCommandBus;
use App\Shared\Application\CommandHandler;
use App\Shared\Application\QueryBus;

/**
 * An administrator chooses the Cardmarket expansion of a set: the link becomes manual, never replaced by a
 * computation. The set is then priced again (queued).
 */
final readonly class LinkSetToExpansionHandler implements CommandHandler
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
    public function __invoke(LinkSetToExpansion $command): void
    {
        /** @var list<SetSummary> $summaries */
        $summaries = $this->queries->ask(new GetSetSummaries([$command->setId]));
        $set = $summaries[0] ?? throw new SetNotFound();
        $edition = null === $command->edition ? null : strtolower($command->edition);
        if (null !== $edition && !\in_array($edition, array_map(strtolower(...), $this->modules->find($set->game)?->separateEditions() ?? []), true)) {
            throw new UnknownEdition();
        }

        $this->links->save(SetMarketLink::manual($set->id, $command->expansionId, $edition));
        $this->asyncCommands->dispatchAsync(new RefreshPrices($set->game, [$set->id]));
    }
}
