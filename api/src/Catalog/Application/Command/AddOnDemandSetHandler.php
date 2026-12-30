<?php

declare(strict_types=1);

namespace App\Catalog\Application\Command;

use App\Catalog\Application\Exception\OnDemandSetExists;
use App\Catalog\Application\Exception\OnDemandSetNotFound;
use App\Catalog\Application\Exception\OnDemandSetRefused;
use App\Catalog\Application\Identifiers;
use App\Catalog\Application\OnDemandSetRules;
use App\Catalog\Application\Port\CatalogLogger;
use App\Catalog\Application\Port\OnDemandAdditionQuota;
use App\Catalog\Application\Port\OnDemandSetSources;
use App\Catalog\Domain\Exception\CatalogSourceUnavailable;
use App\Catalog\Domain\Exception\GameNotFound;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Port\OnDemandSet;
use App\Catalog\Domain\Port\SetRepository;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;
use App\Catalog\Domain\SetOrigin;
use App\Shared\Application\CommandHandler;
use App\Shared\Domain\Clock;

/**
 * Creates the set an on-demand source found under a reference (read again from the source: what the user saw may be
 * stale), listed only: its content is loaded when someone follows it (RegisterSetDemand), like any listed set, so
 * that a set nobody follows costs no reading of the source and no image.
 *
 * The set is stored under the first free code of OnDemandSetRules::storageCodes() (SK2-JP, TKN3, TKN4-2), and keeps
 * the code printed on its cards. Returns the id of the set.
 */
final readonly class AddOnDemandSetHandler implements CommandHandler
{
    public function __construct(
        private SetRepository $sets,
        private OnDemandSetSources $sources,
        private Clock $clock,
        private CatalogLogger $logger,
        private ?OnDemandAdditionQuota $quota = null,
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

        // A user's addition takes a share of the day's quota now that the set is about to be added; one from the
        // command line (no user) never does.
        if (null !== $command->addedBy) {
            $this->quota?->claim();
        }

        $set = $this->insert($game, $source->origin(), $found, $command->addedBy);
        $this->logger->info('Catalog set added on demand', ['game' => $game->toString(), 'code' => $set->code(), 'reference' => $found->reference, 'userId' => $command->addedBy]);

        return $set->id()->toString();
    }

    private function insert(GameCode $game, SetOrigin $origin, OnDemandSet $found, ?string $addedBy): Set
    {
        $printed = mb_strtoupper(trim($found->code));
        foreach (OnDemandSetRules::storageCodes($printed, $found->region) as $code) {
            if (null !== $this->sets->findByCode($game, $code)) {
                continue;
            }
            $set = Set::addOnDemand(SetId::generate(), $game, $origin, $code, $printed, $found->region, $found->name, $found->releaseDate, $found->cardCount, $found->reference, $this->clock->now(), $addedBy);
            if ($this->sets->add($set)) {
                return $set;
            }
            // The code, or the reference (unique for an on-demand origin), was taken between the read and the
            // insert: by a concurrent request adding the same list?
            $concurrent = $this->sets->findByOriginRef($game, $origin, $found->reference);
            if (null !== $concurrent) {
                throw new OnDemandSetExists($concurrent->id()->toString());
            }
        }

        throw new OnDemandSetRefused(OnDemandSetRules::UNFIT_CODE);
    }
}
