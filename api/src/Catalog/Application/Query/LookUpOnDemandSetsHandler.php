<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

use App\Catalog\Application\Identifiers;
use App\Catalog\Application\OnDemandSetRules;
use App\Catalog\Application\Port\OnDemandSetSources;
use App\Catalog\Domain\Exception\CatalogSourceUnavailable;
use App\Catalog\Domain\Exception\GameNotFound;
use App\Catalog\Domain\Port\OnDemandSet;
use App\Catalog\Domain\Port\SetRepository;
use App\Shared\Application\QueryHandler;

/**
 * Asks the on-demand source of the game for the sets matching the query, in its order, each with what the catalogue
 * already holds of it. A blank or overlong query finds nothing, without asking the source.
 */
final readonly class LookUpOnDemandSetsHandler implements QueryHandler
{
    public function __construct(
        private SetRepository $sets,
        private OnDemandSetSources $sources,
    ) {
    }

    /**
     * @return list<OnDemandSetView>
     *
     * @throws GameNotFound             when the game has no on-demand source
     * @throws CatalogSourceUnavailable
     */
    public function __invoke(LookUpOnDemandSets $query): array
    {
        $game = Identifiers::gameCode($query->game);
        $source = $this->sources->forGame($game) ?? throw new GameNotFound();

        $text = trim($query->query);
        if ('' === $text || mb_strlen($text) > OnDemandSetRules::MAX_QUERY_LENGTH) {
            return [];
        }

        return array_map(function (OnDemandSet $set) use ($game, $source): OnDemandSetView {
            $existing = OnDemandSetRules::existing($this->sets, $game, $source->origin(), $set);
            $refusal = null !== $existing ? OnDemandSetRules::EXISTS : OnDemandSetRules::refusal($set);

            return new OnDemandSetView(
                $set->reference,
                $set->page,
                $set->name,
                mb_strtoupper(trim($set->code)),
                $set->region,
                $set->cardCount,
                $set->releaseDate?->format('Y-m-d'),
                null === $refusal,
                $refusal,
                $existing?->id()->toString(),
                $existing?->printedCode(),
            );
        }, $source->lookUp($text));
    }
}
