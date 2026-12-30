<?php

declare(strict_types=1);

namespace App\Catalog\Application\Command;

use App\Catalog\Application\Identifiers;
use App\Catalog\Application\Port\CatalogLogger;
use App\Catalog\Application\Port\GameRegistry;
use App\Catalog\Domain\Exception\CatalogSourceUnavailable;
use App\Catalog\Domain\Port\RegionalNumberingRepository;
use App\Catalog\Domain\Port\SetRepository;
use App\Catalog\Domain\Set;
use App\Shared\Application\CommandHandler;

/**
 * Gives every set of the game the codes and numbering its regional code source knows. Idempotent: a set whose codes
 * and numbering are unchanged is not written. A set the source does not find is logged and keeps what it had (a miss
 * of the source erases nothing). Nothing is written when the source cannot be read. A game without such a source
 * does nothing. The sets added on demand are left out.
 */
final readonly class SyncRegionalCodesHandler implements CommandHandler
{
    public function __construct(
        private GameRegistry $games,
        private SetRepository $sets,
        private RegionalNumberingRepository $numberings,
        private CatalogLogger $logger,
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
            return new SyncRegionalCodesResult(0, 0, 0, 0);
        }

        // A set added on demand is known by its own source only: the regional code source may confuse it with another.
        $sets = array_values(array_filter($this->sets->ofGame($game), static fn (Set $set): bool => $set->comesFromGameSource()));
        $names = [];
        foreach ($sets as $set) {
            $names[$set->code()] = $set->name();
        }
        $found = $source->find($names);

        $matched = $withCodes = $changed = $notFound = 0;
        foreach ($sets as $set) {
            $entry = $found[$set->code()] ?? null;
            if (null === $entry) {
                $this->logger->info('Catalog set {code} "{name}" not found by the regional code source, skipped', ['game' => $game->toString(), 'code' => $set->code(), 'name' => $set->name()]);
                ++$notFound;
                continue;
            }
            ++$matched;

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
        }

        $this->logger->info('Catalog regional codes synchronised', [
            'game' => $game->toString(),
            'found' => $matched,
            'withCodes' => $withCodes,
            'changed' => $changed,
            'notFound' => $notFound,
        ]);

        return new SyncRegionalCodesResult($matched, $withCodes, $changed, $notFound);
    }
}
