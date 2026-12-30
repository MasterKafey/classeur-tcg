<?php

declare(strict_types=1);

namespace App\Catalog\Application\Command;

use App\Catalog\Application\Identifiers;
use App\Catalog\Application\Port\CatalogLogger;
use App\Catalog\Application\Port\GameRegistry;
use App\Catalog\Domain\Exception\CatalogSourceUnavailable;
use App\Catalog\Domain\FrenchEdition;
use App\Catalog\Domain\Port\RegionalNumberingRepository;
use App\Catalog\Domain\Port\SetRepository;
use App\Catalog\Domain\RegionalNumbering;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetStatus;
use App\Shared\Application\AsyncCommandBus;
use App\Shared\Application\CommandHandler;
use App\Shared\Domain\Clock;

/**
 * Gives every set of the game the codes and numbering its regional code source knows. Idempotent: a set whose codes
 * and numbering are unchanged is not written. A set the source does not find is logged and keeps what it had (a miss
 * of the source erases nothing). A regional card the source could not match with a card of the set is logged as a
 * warning and left unmapped. A ready set with a French edition whose content was merged by the old numbering rules
 * is synchronised again (the French numbers name the cards of the current numbering, see FrenchEditions): one run
 * of the command fills every French edition, and a second run queues nothing. Nothing is written when the source
 * cannot be read. A game without such a source
 * does nothing. The sets added on demand are left out.
 */
final readonly class SyncRegionalCodesHandler implements CommandHandler
{
    public function __construct(
        private GameRegistry $games,
        private SetRepository $sets,
        private RegionalNumberingRepository $numberings,
        private CatalogLogger $logger,
        private AsyncCommandBus $bus,
        private Clock $clock,
    ) {
    }

    /**
     * @throws CatalogSourceUnavailable
     */
    public function __invoke(SyncRegionalCodes $command): SyncRegionalCodesResult
    {
        $game = Identifiers::gameCode($command->game);
        $source = $this->games->get($game)->regionalCodes();
        if (null === $source) {
            return new SyncRegionalCodesResult(0, 0, 0, 0, 0, 0);
        }

        // A set added on demand is known by its own source only: the regional code source may confuse it with another.
        $sets = array_values(array_filter($this->sets->ofGame($game), static fn (Set $set): bool => $set->comesFromGameSource()));
        $names = [];
        foreach ($sets as $set) {
            $names[$set->code()] = $set->name();
        }
        $found = $source->find($names);

        $matched = $withCodes = $changed = $notFound = $unmatched = $resynchronised = 0;
        foreach ($sets as $set) {
            $entry = $found[$set->code()] ?? null;
            if (null === $entry) {
                $this->logger->info('Catalog set {code} "{name}" not found by the regional code source, skipped', ['game' => $game->toString(), 'code' => $set->code(), 'name' => $set->name()]);
                ++$notFound;
                continue;
            }
            ++$matched;
            foreach ($entry->unmatched as $prefix => $cards) {
                $this->logger->warning('Catalog set {code}: {count} regional cards of {prefix} without an English counterpart, left unmapped: {cards}', [
                    'game' => $game->toString(),
                    'code' => $set->code(),
                    'prefix' => $prefix,
                    'count' => \count($cards),
                    'cards' => implode(', ', $cards),
                ]);
                $unmatched += \count($cards);
            }

            $codesChanged = $set->changeRegionalCodes($entry->codes);
            if ($codesChanged) {
                $this->sets->save($set);
            }
            $numberingChanged = !$this->numberings->of($set->id())->equals($entry->numbering);
            if ($numberingChanged) {
                $this->numberings->save($set->id(), $entry->numbering);
            }
            if ($codesChanged || $numberingChanged) {
                ++$changed;
            }
            if (!$set->regionalCodes()->isEmpty()) {
                ++$withCodes;
            }
            if ($this->resynchroniseForFrenchEdition($set, $entry->numbering)) {
                ++$resynchronised;
            }
        }

        $this->logger->info('Catalog regional codes synchronised', [
            'game' => $game->toString(),
            'found' => $matched,
            'withCodes' => $withCodes,
            'changed' => $changed,
            'notFound' => $notFound,
            'unmatched' => $unmatched,
            'resynchronised' => $resynchronised,
        ]);

        return new SyncRegionalCodesResult($matched, $withCodes, $changed, $notFound, $unmatched, $resynchronised);
    }

    /**
     * Queues the content of a ready set again when it has a French edition but was merged by the old numbering rules.
     * The merge keeps every card and its holdings (see SyncSetContentHandler): only the numbering is brought up to date.
     */
    private function resynchroniseForFrenchEdition(Set $set, RegionalNumbering $numbering): bool
    {
        if (SetStatus::Ready !== $set->status() || $set->hasCurrentContentNumbering()
            || null === FrenchEdition::of($set->code(), $set->regionalCodes(), $numbering)) {
            return false;
        }
        if (!$this->sets->transitionToQueued($set->id(), true, $this->clock->now())) {
            return false;
        }
        $this->bus->dispatchAsync(new SyncSetContent($set->id()->toString()));
        $this->logger->info('Catalog set {code} synchronised again: French edition, content merged by the old numbering', ['game' => $set->game()->toString(), 'code' => $set->code()]);

        return true;
    }
}
