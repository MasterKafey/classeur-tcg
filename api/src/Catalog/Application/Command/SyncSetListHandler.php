<?php

declare(strict_types=1);

namespace App\Catalog\Application\Command;

use App\Catalog\Application\Identifiers;
use App\Catalog\Application\OnDemandSetRules;
use App\Catalog\Application\Port\CatalogLogger;
use App\Catalog\Application\Port\GameRegistry;
use App\Catalog\Domain\Port\SetRepository;
use App\Catalog\Domain\Port\SourceSet;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;
use App\Shared\Application\CommandHandler;
use App\Shared\Domain\Clock;

/**
 * Creates the sets the source lists for the first time and updates the listing of the known ones.
 * Never deletes a set, never touches the content status. An entry whose code cannot be stored is logged and
 * skipped: one odd entry of the source must not stop the whole list. Two runs at once do not clash: the insertion
 * is idempotent (SetRepository::add()), the loser reads the set again and updates it.
 *
 * A known set is found by its code, and the listing may change its source reference (Yu-Gi-Oh!: the reference is
 * the set name). When the source has stable set references (CatalogSource::hasStableSetRefs()), a known set is
 * first found by its reference and keeps its stored code (the source may derive the code from mutable data); a set
 * found by code only, whose reference differs, belongs to another set: the entry is logged and skipped, so that one
 * set's reference never lands on another one's row.
 *
 * A set added on demand (from another source: Yugipedia) is never created, updated or removed here. When the source
 * lists the code it is stored under, it moves to a code of its own (moveAside) and the source's set is created.
 */
final readonly class SyncSetListHandler implements CommandHandler
{
    /** The bounds of catalog_set.code, and of the set code in an image path. */
    public const STORABLE_CODE = '/\A[A-Z0-9-]{1,12}\z/';

    public function __construct(
        private GameRegistry $games,
        private SetRepository $sets,
        private CatalogLogger $logger,
        private Clock $clock,
    ) {
    }

    public function __invoke(SyncSetList $command): SyncSetListResult
    {
        $game = Identifiers::gameCode($command->game);
        $module = $this->games->get($game);

        $source = $module->source();
        $stableRefs = $source->hasStableSetRefs();

        $created = $updated = $unchanged = $skipped = 0;
        foreach (self::oneEntryPerCode($source->listSets()) as $code => $entry) {
            $code = (string) $code; // a numeric code became an integer key
            if (1 !== preg_match(self::STORABLE_CODE, $code)) {
                $this->logger->warning('Catalog set code unfit for storage, set skipped', ['game' => $game->toString(), 'code' => $code]);
                ++$skipped;
                continue;
            }

            $set = $stableRefs ? $this->sets->findBySourceRef($game, $entry->sourceRef) : null;
            $set = null !== $set && $set->comesFromGameSource() ? $set : null;
            $set ??= $this->sets->findByCode($game, $code);
            if (null !== $set && !$set->comesFromGameSource()) {
                if (!$this->moveAside($set)) {
                    ++$skipped;
                    continue;
                }
                $set = null;
            }
            if (null === $set) {
                if ($this->sets->add(Set::list(SetId::generate(), $game, $code, $entry->name, $entry->releaseDate, $entry->declaredCardCount, $entry->sourceRef, $this->clock->now()))) {
                    ++$created;
                    continue;
                }
                // A concurrent synchronisation inserted it between the read and the insert: read it again.
                $set = $this->sets->findByCode($game, $code) ?? throw new \LogicException('A set refused as a duplicate must exist.');
            }
            if (!$set->comesFromGameSource()) {
                // Added on demand under this code between the read and the insert: the next run moves it.
                $this->logger->warning('Catalog set code held by a set added on demand, set skipped', [
                    'game' => $game->toString(),
                    'code' => $code,
                    'sourceRef' => $entry->sourceRef,
                    'origin' => $set->origin()->value,
                ]);
                ++$skipped;
                continue;
            }
            if ($stableRefs && $set->sourceRef() !== $entry->sourceRef) {
                $this->logger->warning('Catalog set code held by another set, set skipped', [
                    'game' => $game->toString(),
                    'code' => $code,
                    'sourceRef' => $entry->sourceRef,
                    'heldBy' => $set->sourceRef(),
                ]);
                ++$skipped;
                continue;
            }

            if (self::sameListing($set, $entry)) {
                ++$unchanged;
                continue;
            }

            $set->updateListing($entry->name, $entry->releaseDate, $entry->declaredCardCount, $entry->sourceRef);
            $this->sets->save($set);
            ++$updated;
        }

        $this->logger->info('Catalog set list synchronised', [
            'game' => $game->toString(),
            'created' => $created,
            'updated' => $updated,
            'unchanged' => $unchanged,
            'skipped' => $skipped,
        ]);

        return new SyncSetListResult($created, $updated, $unchanged, $skipped);
    }

    /**
     * Moves a set added on demand off the code the game's source now lists, to the first free code of its own
     * (OnDemandSetRules::storageCodes): the same set, same id and printed code, so that its holdings follow. False
     * when no code is free (the source's set is then skipped).
     */
    private function moveAside(Set $set): bool
    {
        $held = $set->code();
        foreach (OnDemandSetRules::storageCodes($set->printedCode(), $set->region()) as $code) {
            if ($code === $held || null !== $this->sets->findByCode($set->game(), $code)) {
                continue;
            }
            $set->moveToCode($code);
            $this->sets->save($set);
            $this->logger->info('Catalog set added on demand moved to a code of its own', [
                'game' => $set->game()->toString(),
                'set' => $set->id()->toString(),
                'from' => $held,
                'to' => $code,
            ]);

            return true;
        }
        $this->logger->warning('Catalog set code held by a set added on demand, set skipped', [
            'game' => $set->game()->toString(),
            'code' => $held,
            'origin' => $set->origin()->value,
        ]);

        return false;
    }

    /**
     * A code listed several times (reprints) keeps the entry with the most cards, then the smallest
     * source reference: the same choice whatever the order of the source.
     *
     * @param list<SourceSet> $entries
     *
     * @return array<string, SourceSet> keyed by the normalized code
     */
    private static function oneEntryPerCode(array $entries): array
    {
        $chosen = [];
        foreach ($entries as $entry) {
            $code = mb_strtoupper(trim($entry->code));
            $current = $chosen[$code] ?? null;
            if (null === $current
                || $entry->declaredCardCount > $current->declaredCardCount
                || ($entry->declaredCardCount === $current->declaredCardCount && strcmp($entry->sourceRef, $current->sourceRef) < 0)) {
                $chosen[$code] = $entry;
            }
        }

        return $chosen;
    }

    private static function sameListing(Set $set, SourceSet $entry): bool
    {
        return $set->name() === $entry->name
            && $set->releaseDate()?->format('Y-m-d') === $entry->releaseDate?->format('Y-m-d')
            && $set->declaredCardCount() === $entry->declaredCardCount
            && $set->sourceRef() === $entry->sourceRef;
    }
}
