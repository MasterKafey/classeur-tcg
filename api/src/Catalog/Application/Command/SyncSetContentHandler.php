<?php

declare(strict_types=1);

namespace App\Catalog\Application\Command;

use App\Catalog\Application\Exception\UnsafeRenumbering;
use App\Catalog\Application\Identifiers;
use App\Catalog\Application\Port\CatalogLogger;
use App\Catalog\Application\Port\GameRegistry;
use App\Catalog\Application\Port\OnDemandSetSources;
use App\Catalog\Application\Port\PrintingHoldings;
use App\Catalog\Application\Port\QuickEntryContents;
use App\Catalog\Domain\Card;
use App\Catalog\Domain\CardId;
use App\Catalog\Domain\Event\SetContentSynced;
use App\Catalog\Domain\Exception\CatalogSourceUnavailable;
use App\Catalog\Domain\Exception\InvalidLocalizedNames;
use App\Catalog\Domain\Exception\InvalidSourceData;
use App\Catalog\Domain\Finish;
use App\Catalog\Domain\LocalizedNames;
use App\Catalog\Domain\Port\CardRepository;
use App\Catalog\Domain\Port\GameModule;
use App\Catalog\Domain\Port\GameRules;
use App\Catalog\Domain\Port\RarityRepository;
use App\Catalog\Domain\Port\SetRepository;
use App\Catalog\Domain\Port\SourceCard;
use App\Catalog\Domain\Rarity;
use App\Catalog\Domain\RarityCode;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SyncError;
use App\Shared\Application\AsyncCommandBus;
use App\Shared\Application\CommandHandler;
use App\Shared\Application\EventPublisher;
use App\Shared\Application\TransactionalSession;
use App\Shared\Domain\Clock;

/**
 * Loads a set's content from its source (its game's own, or the one it was added from on demand) and merges it: cards and printings are created or updated,
 * names are updated, nothing is ever removed. A source failure marks the set failed with a code and is not
 * rethrown (no Messenger retry: RefreshTrackedSets tries again).
 *
 * @phpstan-type PlannedCard array{source: SourceCard, names: LocalizedNames, printings: list<array{RarityCode, Finish, ?int}>}
 */
final readonly class SyncSetContentHandler implements CommandHandler
{
    /**
     * The bounds of catalog_card.number: letters, digits, hyphen and the few marks collectors numbers use (123a,
     * 7★, 5†, CLB-662); never "+", "<" or other symbols. A card outside them is logged and skipped, the rest of the set goes on.
     */
    private const STORABLE_NUMBER = '/\A[\p{L}\p{N}★☆†‡•-]{1,16}\z/u';

    /** The bound of catalog_card.source_card_id (VARCHAR(64)). A card beyond it is logged and skipped like the others. */
    private const SOURCE_CARD_ID_MAX_LENGTH = 64;

    public function __construct(
        private GameRegistry $games,
        private SetRepository $sets,
        private CardRepository $cards,
        private RarityRepository $rarities,
        private TransactionalSession $transaction,
        private AsyncCommandBus $bus,
        private Clock $clock,
        private CatalogLogger $logger,
        private EventPublisher $events,
        private QuickEntryContents $quickEntryContents,
        private PrintingHoldings $holdings,
        private ?OnDemandSetSources $onDemandSources = null,
    ) {
    }

    public function __invoke(SyncSetContent $command): void
    {
        $set = $this->sets->get(Identifiers::setId($command->setId));
        $module = $this->games->get($set->game());

        // Status writes stay outside the merge transaction, so that a failure is always recorded.
        $set->markSyncing($this->clock->now());
        $this->sets->save($set);

        try {
            $this->synchronise($set, $module);
        } catch (\Throwable $e) {
            // Unexpected (a bug, the database...): never leave the set syncing, which nothing would retry.
            // Written without the objects in memory, then rethrown so that Messenger retries the job.
            $this->logger->error('Catalog set content synchronisation crashed', [
                'set' => $set->id()->toString(),
                'code' => $set->code(),
            ], $e);
            $this->sets->failIfSyncing($set->id(), SyncError::SourceUnavailable, $this->clock->now());

            throw $e;
        }
    }

    private function synchronise(Set $set, GameModule $module): void
    {
        $rules = $module->rules();
        $this->rarities->upsertAll($set->game(), $rules->rarities());

        try {
            $sourceCards = $this->storable($set, $this->fetch($set, $module));
            if ([] === $sourceCards) {
                $this->fail($set, SyncError::SourceEmpty);

                return;
            }
            [$planned, $unknownRarities] = $this->plan($set, $rules, $sourceCards);
        } catch (CatalogSourceUnavailable) {
            $this->fail($set, SyncError::SourceUnavailable);

            return;
        } catch (InvalidSourceData) {
            $this->fail($set, SyncError::InvalidSourceData);

            return;
        }

        try {
            $this->transaction->transactional(
                function () use ($set, $planned, $unknownRarities): void {
                    $this->merge($set, $planned, $unknownRarities);
                },
                'catalog.set_content.'.$set->id()->toString(),
            );
        } catch (UnsafeRenumbering $e) {
            // Rolled back: the stored content is untouched. RefreshTrackedSets tries again, and fails the same way
            // until someone looks at the logged card.
            $this->logger->error('Catalog set content not merged: a stored card cannot be placed safely', [
                'set' => $set->id()->toString(),
                'code' => $set->code(),
                'number' => $e->number,
                'sourceCardId' => $e->sourceCardId,
            ], $e);
            $this->fail($set, SyncError::InvalidSourceData);

            return;
        }
        // What the quick-entry preview kept of the set is outdated.
        $this->quickEntryContents->forget($set->id());

        $set->markReady($this->clock->now());
        $this->sets->save($set);
        $this->bus->dispatchAsync(new DownloadSetImages($set->id()->toString()));
        $this->bus->dispatchAsync(new DownloadPrintingImages($set->id()->toString()));
        $this->events->publish(new SetContentSynced($set->id()->toString(), $set->game()->toString(), $this->clock->now()));
    }

    /**
     * The cards of the set from the source it comes from: a set added on demand is never read from the game's own
     * source (it does not know it), and fails as unavailable when its source is gone.
     *
     * @return list<SourceCard>
     *
     * @throws CatalogSourceUnavailable
     * @throws InvalidSourceData
     */
    private function fetch(Set $set, GameModule $module): array
    {
        if ($set->comesFromGameSource()) {
            return $module->source()->fetchSet($set->sourceRef(), $set->code());
        }

        $source = $this->onDemandSources?->of($set->game(), $set->origin())
            ?? throw new CatalogSourceUnavailable(\sprintf('no source for the sets added from %s', $set->origin()->value));

        return $source->fetchSet($set->sourceRef(), $set->printedCode());
    }

    /**
     * Everything is checked and computed before the first write: invalid data leaves the stored content untouched.
     *
     * @param list<SourceCard> $sourceCards
     *
     * @return array{array<string, PlannedCard>, list<Rarity>}
     *
     * @throws InvalidSourceData
     */
    private function plan(Set $set, GameRules $rules, array $sourceCards): array
    {
        /** @var array<string, array{source: SourceCard, names: LocalizedNames}> $cards */
        $cards = [];
        /** @var array<string, list<RarityCode>> $raritiesByNumber */
        $raritiesByNumber = [];
        /** @var array<string, array<string, list<Finish>>> $finishes number => rarity => finishes, in source order */
        $finishes = [];
        /** @var array<string, array<string, array<string, int>>> $cardmarketIds number => rarity => finish => first id given by the source */
        $cardmarketIds = [];
        /** @var array<string, string|null> $labels rarity => first label given by the source */
        $labels = [];

        foreach ($sourceCards as $sourceCard) {
            $number = $sourceCard->number;
            // The same number twice is one card: the first entry gives the card, every entry gives printings.
            if (!isset($cards[$number])) {
                try {
                    $names = LocalizedNames::fromArray($sourceCard->names);
                } catch (InvalidLocalizedNames $e) {
                    throw new InvalidSourceData(previous: $e);
                }
                $cards[$number] = ['source' => $sourceCard, 'names' => $names];
                $raritiesByNumber[$number] = [];
                $finishes[$number] = [];
            }

            foreach ($sourceCard->printings as $printing) {
                $code = $printing->rarity->toString();
                if (!isset($finishes[$number][$code])) {
                    $raritiesByNumber[$number][] = $printing->rarity;
                    $finishes[$number][$code] = [];
                }
                if (!\in_array($printing->finish, $finishes[$number][$code], true)) {
                    $finishes[$number][$code][] = $printing->finish;
                }
                if (null !== $printing->cardmarketId) {
                    $cardmarketIds[$number][$code][$printing->finish->value] ??= $printing->cardmarketId;
                }
                $labels[$code] ??= $printing->sourceLabel;
            }
        }

        $corrected = $rules->applySetRules($set->code(), $raritiesByNumber);
        $known = array_map(static fn (Rarity $rarity): string => $rarity->code->toString(), $rules->rarities());

        $planned = [];
        $unknown = [];
        foreach ($cards as $number => $card) {
            $codes = $corrected[$number] ?? [];
            if ([] === $codes) {
                $codes = [$rules->defaultRarity()];
            }

            $printings = [];
            foreach ($codes as $code) {
                // A rarity added by the set rules has no finish in the source: normal.
                foreach ($finishes[$number][$code->toString()] ?? [Finish::Normal] as $finish) {
                    $printings[] = [$code, $finish, $cardmarketIds[$number][$code->toString()][$finish->value] ?? null];
                }
                if (!\in_array($code->toString(), $known, true)) {
                    $unknown[$code->toString()] = Rarity::unknown($set->game(), $code, $labels[$code->toString()] ?? null);
                }
            }

            $planned[$number] = ['source' => $card['source'], 'names' => $card['names'], 'printings' => $printings];
        }

        return [$planned, array_values($unknown)];
    }

    /**
     * @param array<string, PlannedCard> $planned
     * @param list<Rarity>               $unknownRarities
     */
    private function merge(Set $set, array $planned, array $unknownRarities): void
    {
        if ([] !== $unknownRarities) {
            $this->rarities->upsertAll($set->game(), $unknownRarities);
        }

        $existing = $this->placeStoredCards($set, $planned);

        foreach ($planned as $number => $entry) {
            $number = (string) $number;
            $source = $entry['source'];
            $card = $existing[$number] ?? null;
            if (null === $card) {
                $card = Card::create(CardId::generate(), $set->id(), $number, $entry['names'], $source->attributes, $source->sourceCardId, $source->cardmarketId);
            } else {
                $card->rename($entry['names']);
                $card->changeAttributes($source->attributes);
                $card->refreshCardmarketId($source->cardmarketId);
                $card->refreshSourceCardId($source->sourceCardId);
            }

            foreach ($entry['printings'] as [$rarity, $finish, $cardmarketId]) {
                $card->addPrinting($rarity, $finish, $cardmarketId);
            }
            $this->cards->save($card);
        }
    }

    /**
     * Puts each stored card where the source now lists it, before the merge writes the planned content.
     *
     * Each planned number takes the stored row of the same source card: the one already on that number, else any
     * other one, which moves there with its identifier (WC4-003 once held the European card now E003; LOB-003 Dark
     * Magician now on 005): what the collections hold of it follows the card, never its old number.
     *
     * An older numbering could store a card twice (LOB: Celtic Guardian on 005 and 007). A row left over of a card
     * that has its row is a duplicate: its copies and movements go onto the kept row's printing of the same rarity
     * and finish (added when missing), then it is removed.
     *
     * A row whose card the source no longer lists may follow the source on its own number (the source card id
     * changed): it is the only row a planned card's identifier is written over. When such a row sits on a number
     * another stored card moves to, nothing tells where its copies belong: UnsafeRenumbering, and the caller rolls
     * everything back.
     *
     * The moving rows first get a temporary number, so that chains and swaps never meet the unique set and number
     * constraint.
     *
     * @param array<string, PlannedCard> $planned
     *
     * @return array<string, Card> planned number => stored row to update there
     *
     * @throws UnsafeRenumbering
     */
    private function placeStoredCards(Set $set, array $planned): array
    {
        $stored = $this->cards->ofSet($set->id());
        usort($stored, static fn (Card $a, Card $b): int => strnatcmp($a->number(), $b->number()));
        $byNumber = [];
        foreach ($stored as $card) {
            $byNumber[$card->number()] = $card;
        }

        /** @var array<string, Card> $paired planned number => stored row of the same source card */
        $paired = [];
        /** @var array<string, true> $used card id => paired */
        $used = [];
        foreach ($planned as $number => $entry) {
            $number = (string) $number;
            $card = $byNumber[$number] ?? null;
            if (null !== $card && $card->sourceCardId() === $entry['source']->sourceCardId) {
                $paired[$number] = $card;
                $used[$card->id()->toString()] = true;
            }
        }
        foreach ($planned as $number => $entry) {
            $number = (string) $number;
            if (isset($paired[$number])) {
                continue;
            }
            foreach ($stored as $card) {
                if (!isset($used[$card->id()->toString()]) && $card->sourceCardId() === $entry['source']->sourceCardId) {
                    $paired[$number] = $card;
                    $used[$card->id()->toString()] = true;
                    break;
                }
            }
        }

        /** @var array<string, Card> $keptBySource source card id => paired row */
        $keptBySource = [];
        foreach ($paired as $card) {
            $keptBySource[$card->sourceCardId()] ??= $card;
        }

        /** @var list<array{Card, Card}> $duplicates [duplicate, kept] */
        $duplicates = [];
        /** @var array<string, Card> $staying number => row neither paired nor removed, on that number */
        $staying = [];
        foreach ($stored as $card) {
            if (isset($used[$card->id()->toString()])) {
                continue;
            }
            $kept = $keptBySource[$card->sourceCardId()] ?? null;
            if (null !== $kept) {
                $duplicates[] = [$card, $kept];
            } elseif (isset($planned[$card->number()]) && !isset($paired[$card->number()])) {
                // The source card id changed on this number, and the old card is listed nowhere any more.
                $paired[$card->number()] = $card;
            } else {
                $staying[$card->number()] = $card;
            }
        }

        foreach ($paired as $number => $card) {
            $number = (string) $number;
            if ($card->number() !== $number && isset($staying[$number])) {
                throw new UnsafeRenumbering($number, $staying[$number]->sourceCardId());
            }
        }

        foreach ($duplicates as [$duplicate, $kept]) {
            $this->mergeDuplicate($set, $duplicate, $kept);
        }

        $moving = array_filter($paired, static fn (Card $card, int|string $number): bool => $card->number() !== (string) $number, \ARRAY_FILTER_USE_BOTH);
        foreach ($moving as $card) {
            $card->renumber('~'.substr(str_replace('-', '', $card->id()->toString()), -15));
            $this->cards->save($card);
        }
        foreach ($moving as $number => $card) {
            $this->logger->info('Catalog card moved to its new number', ['game' => $set->game()->toString(), 'set' => $set->code(), 'from' => $card->number(), 'to' => (string) $number, 'sourceCardId' => $card->sourceCardId()]);
            $card->renumber((string) $number);
            $this->cards->save($card);
        }

        return $paired;
    }

    /**
     * The copies held of $duplicate go onto $kept, printing by printing (same rarity and finish), then it is removed.
     */
    private function mergeDuplicate(Set $set, Card $duplicate, Card $kept): void
    {
        foreach ($duplicate->printings() as $printing) {
            $kept->addPrinting($printing->rarity(), $printing->finish());
        }
        // The printings the kept row already had keep their stored identifiers; the added ones are stored with theirs.
        $this->cards->save($kept);

        foreach ($duplicate->printings() as $printing) {
            foreach ($kept->printings() as $target) {
                if ($target->rarity()->equals($printing->rarity()) && $target->finish() === $printing->finish()) {
                    $this->holdings->transfer($printing->id()->toString(), $target->id()->toString(), $kept->id()->toString());
                }
            }
        }
        $this->cards->removeDuplicate($duplicate, $kept);
        $this->logger->info('Catalog duplicate card merged into the card it stands for', ['game' => $set->game()->toString(), 'set' => $set->code(), 'number' => $duplicate->number(), 'into' => $kept->number(), 'sourceCardId' => $kept->sourceCardId()]);
    }

    /**
     * @param list<SourceCard> $sourceCards
     *
     * @return list<SourceCard> the cards whose number and source id can be stored
     */
    private function storable(Set $set, array $sourceCards): array
    {
        $kept = [];
        foreach ($sourceCards as $sourceCard) {
            if (1 !== preg_match(self::STORABLE_NUMBER, $sourceCard->number)) {
                $this->skipped('Catalog card number unfit for storage, card skipped', $set, $sourceCard);
            } elseif (mb_strlen($sourceCard->sourceCardId) > self::SOURCE_CARD_ID_MAX_LENGTH) {
                $this->skipped('Catalog card source id unfit for storage, card skipped', $set, $sourceCard);
            } else {
                $kept[] = $sourceCard;
            }
        }

        return $kept;
    }

    private function skipped(string $message, Set $set, SourceCard $sourceCard): void
    {
        $this->logger->warning($message, [
            'set' => $set->id()->toString(),
            'code' => $set->code(),
            'number' => $sourceCard->number,
        ]);
    }

    private function fail(Set $set, SyncError $error): void
    {
        $set->markFailed($error, $this->clock->now());
        $this->sets->save($set);
        $this->logger->warning('Catalog set content synchronisation failed', [
            'set' => $set->id()->toString(),
            'code' => $set->code(),
            'error' => $error->value,
        ]);
    }
}
