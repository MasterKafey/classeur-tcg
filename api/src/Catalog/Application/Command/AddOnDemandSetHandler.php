<?php

declare(strict_types=1);

namespace App\Catalog\Application\Command;

use App\Catalog\Application\Exception\OnDemandSetExists;
use App\Catalog\Application\Exception\OnDemandSetNotFound;
use App\Catalog\Application\Exception\OnDemandSetRefused;
use App\Catalog\Application\Identifiers;
use App\Catalog\Application\OnDemandSetRules;
use App\Catalog\Application\Port\CatalogLogger;
use App\Catalog\Application\Port\OnDemandSetSources;
use App\Catalog\Domain\Exception\CatalogSourceUnavailable;
use App\Catalog\Domain\Exception\GameNotFound;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Port\OnDemandSet;
use App\Catalog\Domain\Port\SetRepository;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;
use App\Catalog\Domain\SetOrigin;
use App\Shared\Application\AsyncCommandBus;
use App\Shared\Application\CommandHandler;
use App\Shared\Domain\Clock;

/**
 * Creates the set an on-demand source found under a reference (read again from the source: what the user saw may be
 * stale), then queues the synchronisation of its content: the cards are read by the worker, never in the request.
 *
 * The set keeps the code printed on its cards. When another set of the game holds it, the set is stored under a code
 * of its own: the printed code and its region (SK2-JP), else the printed code and a counter (TKN4-2), so that the
 * set list of the game's own source never meets it. Returns the id of the set.
 */
final readonly class AddOnDemandSetHandler implements CommandHandler
{
    /** Codes tried after the printed one and its region, before giving up. */
    private const MAX_COUNTER = 99;

    public function __construct(
        private SetRepository $sets,
        private OnDemandSetSources $sources,
        private AsyncCommandBus $bus,
        private Clock $clock,
        private CatalogLogger $logger,
    ) {
    }

    /**
     * @throws GameNotFound             when the game has no on-demand source
     * @throws OnDemandSetNotFound      when the reference names no set with a card list
     * @throws OnDemandSetRefused       when the set cannot be added (too many cards, none, code unfit for storage)
     * @throws OnDemandSetExists        when the catalogue already holds the set
     * @throws CatalogSourceUnavailable
     */
    public function __invoke(AddOnDemandSet $command): string
    {
        $game = Identifiers::gameCode($command->game);
        $source = $this->sources->forGame($game) ?? throw new GameNotFound();

        $found = '' === trim($command->reference) ? null : $source->find(trim($command->reference));
        if (null === $found) {
            throw new OnDemandSetNotFound();
        }
        $refusal = OnDemandSetRules::refusal($found);
        if (null !== $refusal) {
            throw new OnDemandSetRefused($refusal);
        }
        $existing = OnDemandSetRules::existing($this->sets, $game, $source->origin(), $found);
        if (null !== $existing) {
            throw new OnDemandSetExists($existing->id()->toString());
        }

        $set = $this->insert($game, $source->origin(), $found);
        $this->logger->info('Catalog set added on demand', ['game' => $game->toString(), 'code' => $set->code(), 'reference' => $found->reference]);

        if ($this->sets->transitionToQueued($set->id(), false, $this->clock->now())) {
            $this->bus->dispatchAsync(new SyncSetContent($set->id()->toString()));
        }

        return $set->id()->toString();
    }

    private function insert(GameCode $game, SetOrigin $origin, OnDemandSet $found): Set
    {
        $printed = mb_strtoupper(trim($found->code));
        foreach ($this->codes($printed, $found->region) as $code) {
            if (null !== $this->sets->findByCode($game, $code)) {
                continue;
            }
            $set = Set::addOnDemand(SetId::generate(), $game, $origin, $code, $printed, $found->region, $found->name, $found->releaseDate, $found->cardCount, $found->reference, $this->clock->now());
            if ($this->sets->add($set)) {
                return $set;
            }
            // Taken between the read and the insert: added by a concurrent request from the same reference?
            $concurrent = $this->sets->findByOriginRef($game, $origin, $found->reference);
            if (null !== $concurrent) {
                throw new OnDemandSetExists($concurrent->id()->toString());
            }
        }

        throw new OnDemandSetRefused(OnDemandSetRules::UNFIT_CODE);
    }

    /** @return iterable<string> the codes to try, each fit for storage */
    private function codes(string $printed, ?string $region): iterable
    {
        yield $printed;
        if (null !== $region && !\in_array(mb_strtoupper($region), ['EN', 'NA', 'EU'], true)) {
            $regional = $printed.'-'.mb_strtoupper($region);
            if (1 === preg_match(SyncSetListHandler::STORABLE_CODE, $regional)) {
                yield $regional;
            }
        }
        for ($counter = 2; $counter <= self::MAX_COUNTER; ++$counter) {
            $numbered = $printed.'-'.$counter;
            if (1 === preg_match(SyncSetListHandler::STORABLE_CODE, $numbered)) {
                yield $numbered;
            }
        }
    }
}
