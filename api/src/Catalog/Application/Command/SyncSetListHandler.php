<?php

declare(strict_types=1);

namespace App\Catalog\Application\Command;

use App\Catalog\Application\Identifiers;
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
 * A known set is first looked up by its source reference, when the list gives that reference to this entry only
 * (some sources derive the code from mutable data): found, it is updated and keeps its stored code. Otherwise by
 * code. A set found by code whose reference is still listed under another entry belongs to that entry: the new
 * entry is logged and skipped, so that one set's reference never lands on another one's row.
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

        $entries = self::oneEntryPerCode($module->source()->listSets());
        $listedRefs = array_count_values(array_map(static fn (SourceSet $entry): string => $entry->sourceRef, array_values($entries)));

        $created = $updated = $unchanged = $skipped = 0;
        foreach ($entries as $code => $entry) {
            $code = (string) $code; // a numeric code became an integer key
            if (1 !== preg_match(self::STORABLE_CODE, $code)) {
                $this->logger->warning('Catalog set code unfit for storage, set skipped', ['game' => $game->toString(), 'code' => $code]);
                ++$skipped;
                continue;
            }

            $set = 1 === ($listedRefs[$entry->sourceRef] ?? 0) ? $this->sets->findBySourceRef($game, $entry->sourceRef) : null;
            $set ??= $this->sets->findByCode($game, $code);
            if (null !== $set && $set->sourceRef() !== $entry->sourceRef && $this->claimedByAnotherEntry($set, $listedRefs)) {
                $this->logger->warning('Catalog set code held by another listed set, set skipped', [
                    'game' => $game->toString(),
                    'code' => $code,
                    'sourceRef' => $entry->sourceRef,
                    'heldBy' => $set->sourceRef(),
                ]);
                ++$skipped;
                continue;
            }
            if (null === $set) {
                if ($this->sets->add(Set::list(SetId::generate(), $game, $code, $entry->name, $entry->releaseDate, $entry->declaredCardCount, $entry->sourceRef, $this->clock->now()))) {
                    ++$created;
                    continue;
                }
                // A concurrent synchronisation inserted it between the read and the insert: read it again.
                $set = $this->sets->findByCode($game, $code) ?? throw new \LogicException('A set refused as a duplicate must exist.');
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

    /**
     * Whether another entry of the list finds this set by its reference: that reference is listed once, and this set
     * is the only one holding it. A reference listed several times, or held by several sets, is looked up by code.
     *
     * @param array<string, int> $listedRefs number of entries per source reference
     */
    private function claimedByAnotherEntry(Set $set, array $listedRefs): bool
    {
        return 1 === ($listedRefs[$set->sourceRef()] ?? 0)
            && true === $this->sets->findBySourceRef($set->game(), $set->sourceRef())?->id()->equals($set->id());
    }

    private static function sameListing(Set $set, SourceSet $entry): bool
    {
        return $set->name() === $entry->name
            && $set->releaseDate()?->format('Y-m-d') === $entry->releaseDate?->format('Y-m-d')
            && $set->declaredCardCount() === $entry->declaredCardCount
            && $set->sourceRef() === $entry->sourceRef;
    }
}
