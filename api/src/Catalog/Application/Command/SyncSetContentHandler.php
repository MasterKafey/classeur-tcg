<?php

declare(strict_types=1);

namespace App\Catalog\Application\Command;

use App\Catalog\Application\Identifiers;
use App\Catalog\Application\Port\CatalogLogger;
use App\Catalog\Application\Port\GameRegistry;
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
 * Loads a set's content from its game's source and merges it: cards and printings are created or updated,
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
            $sourceCards = $this->storable($set, $module->source()->fetchSet($set->sourceRef(), $set->code()));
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

        $this->transaction->transactional(
            function () use ($set, $planned, $unknownRarities): void {
                $this->merge($set, $planned, $unknownRarities);
            },
            'catalog.set_content.'.$set->id()->toString(),
        );
        // What the quick-entry preview kept of the set is outdated.
        $this->quickEntryContents->forget($set->id());

        $set->markReady($this->clock->now());
        $this->sets->save($set);
        $this->bus->dispatchAsync(new DownloadSetImages($set->id()->toString()));
        $this->bus->dispatchAsync(new DownloadPrintingImages($set->id()->toString()));
        $this->events->publish(new SetContentSynced($set->id()->toString(), $set->game()->toString(), $this->clock->now()));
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

        $existing = [];
        foreach ($this->cards->ofSet($set->id()) as $card) {
            $existing[$card->number()] = $card;
        }
        $existing = $this->moveRenumberedCards($set, $existing, $planned);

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
     * A stored card the source now lists, alone, under another number moves to that number with its identifier
     * (WC4-003 once held the European card now numbered E003, LOB-003 Dark Magician now on 005): the collections
     * keep the card they hold instead of seeing it renamed into another one. A card the source still lists under its
     * number, or under several numbers, or whose source identifier several stored cards share, stays. The moving
     * cards first get a temporary number, so that chains and swaps never meet the unique set and number constraint.
     *
     * @param array<string, Card>        $existing number => stored card
     * @param array<string, PlannedCard> $planned
     *
     * @return array<string, Card> number => stored card, after the moves
     */
    private function moveRenumberedCards(Set $set, array $existing, array $planned): array
    {
        /** @var array<string, list<string>> $plannedNumbers source card id => planned numbers */
        $plannedNumbers = [];
        foreach ($planned as $number => $entry) {
            $plannedNumbers[$entry['source']->sourceCardId][] = (string) $number;
        }
        /** @var array<string, int> $storedCount source card id => stored cards */
        $storedCount = [];
        foreach ($existing as $card) {
            $storedCount[$card->sourceCardId()] = ($storedCount[$card->sourceCardId()] ?? 0) + 1;
        }

        /** @var array<string, string> $moves current number => new number */
        $moves = [];
        foreach ($existing as $number => $card) {
            $number = (string) $number;
            $targets = $plannedNumbers[$card->sourceCardId()] ?? [];
            if (1 === \count($targets) && $targets[0] !== $number && 1 === $storedCount[$card->sourceCardId()]) {
                $moves[$number] = $targets[0];
            }
        }
        // A target held by a card that stays is not free: that move is dropped (and so on, until none is).
        do {
            $dropped = false;
            foreach ($moves as $from => $to) {
                if (isset($existing[$to]) && !isset($moves[$to])) {
                    unset($moves[$from]);
                    $dropped = true;
                }
            }
        } while ($dropped);
        if ([] === $moves) {
            return $existing;
        }

        foreach (array_keys($moves) as $from) {
            $card = $existing[$from];
            $card->renumber('~'.substr(str_replace('-', '', $card->id()->toString()), -15));
            $this->cards->save($card);
        }
        $moved = [];
        foreach ($moves as $from => $to) {
            $card = $existing[$from];
            $card->renumber($to);
            $this->cards->save($card);
            $moved[$to] = $card;
            $this->logger->info('Catalog card moved to its new number', ['game' => $set->game()->toString(), 'set' => $set->code(), 'from' => (string) $from, 'to' => $to, 'sourceCardId' => $card->sourceCardId()]);
        }
        foreach (array_keys($moves) as $from) {
            unset($existing[$from]);
        }
        foreach ($moved as $to => $card) {
            $existing[(string) $to] = $card;
        }

        return $existing;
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
