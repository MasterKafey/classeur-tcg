<?php

declare(strict_types=1);

namespace App\LegacyImport\Application;

use App\Catalog\Application\Command\SyncSetList;
use App\Catalog\Application\Command\SyncSetNow;
use App\Catalog\Application\Command\ValidateCardName;
use App\Catalog\Application\Query\FindSetByCode;
use App\Catalog\Application\Query\GetSetPrintings;
use App\Catalog\Application\Query\PrintingView;
use App\Catalog\Application\Query\SetSummary;
use App\Collection\Application\Command\FollowSet;
use App\Collection\Application\Command\ImportHoldings;
use App\Collection\Application\Command\ImportResult;
use App\Collection\Application\Query\GetImportedHoldings;
use App\Collection\Application\Query\HoldingView;
use App\Identity\Application\Query\FindUserByEmail;
use App\Identity\Application\Query\UserView;
use App\LegacyImport\Application\Port\LegacyCard;
use App\LegacyImport\Application\Port\LegacyHolding;
use App\LegacyImport\Application\Port\LegacyPrice;
use App\LegacyImport\Application\Port\LegacySet;
use App\LegacyImport\Application\Port\LegacySource;
use App\Pricing\Application\Command\ImportPriceHistory;
use App\Pricing\Application\Command\ImportPriceHistoryResult;
use App\Pricing\Application\Command\LinkSetToExpansion;
use App\Pricing\Application\Command\RefreshPrices;
use App\Pricing\Application\Query\HasManualSetLink;
use App\Shared\Application\AsyncCommandBus;
use App\Shared\Application\CommandBus;
use App\Shared\Application\QueryBus;
use App\Shared\Domain\DomainException;

/**
 * Brings the data of the old site (site/) into the Classeur account of its owner, through the contracts of the
 * other contexts only: sets loaded and followed, holdings imported in French, validated French names, price
 * history, Cardmarket expansions, then today's prices queued. Replaying it adds nothing. A holding is matched to a
 * printing by (set code, number in upper case without spaces, rarity code); the old site stores the number without
 * the set prefix ("001", "A01"), as Classeur does. A dry run reads and matches everything but dispatches no command.
 */
final readonly class ImportLegacyData
{
    public const GAME = 'yugioh';
    private const LANGUAGE = 'fr';

    public function __construct(
        private LegacySource $source,
        private QueryBus $queries,
        private CommandBus $commands,
        private AsyncCommandBus $asyncCommands,
    ) {
    }

    /**
     * @throws ImportRefused          before anything is written
     * @throws CollectionImportFailed when Collection refuses the holdings (none is added)
     */
    public function __invoke(string $email, ?string $legacyUser = null, bool $dryRun = false): ImportReport
    {
        $userId = $this->classeurUser($email);
        $legacyUser = $this->legacyUser($legacyUser);

        $holdings = self::bySet($this->source->holdings($legacyUser));
        $cards = self::bySet($this->source->cards());
        $prices = self::bySet($this->source->prices());

        $setListSynced = false;
        /** @var array<string, array{printingId: string, language: string, quantity: int}> $lines by printing */
        $lines = [];
        $unmatched = [];
        $linked = [];
        $readySetIds = [];
        /** @var list<array{code: string, state: string, legacy: int, unmatched: int, validated: int, good: int, prices: int, printings: list<string>}> $partial */
        $partial = [];

        foreach ($this->legacySets(array_keys($holdings)) as $legacySet) {
            $code = self::key($legacySet->code);
            [$set, $state] = $this->resolveSet($legacySet->code, $dryRun, $setListSynced);
            if (null !== $set && !$dryRun) {
                $this->commands->dispatch(new FollowSet($userId, $set->id));
            }

            /** @var array<string, PrintingView> $byKey "NUMBER|RARITY" => printing */
            $byKey = [];
            /** @var array<string, PrintingView> $byNumber */
            $byNumber = [];
            $loaded = null !== $set && \in_array($state, [SetReport::READY, SetReport::LOADED], true);
            if ($loaded) {
                $readySetIds[] = $set->id;
                /** @var list<PrintingView> $views */
                $views = $this->queries->ask(new GetSetPrintings($set->id));
                foreach ($views as $view) {
                    $key = self::key($view->number).'|'.self::key($view->rarityCode);
                    if (!isset($byKey[$key]) || 'normal' === $view->finish) {
                        $byKey[$key] = $view;
                    }
                    $byNumber[self::key($view->number)] ??= $view;
                }
            }

            $legacyCopies = 0;
            $setUnmatched = 0;
            foreach ($holdings[$code] ?? [] as $holding) {
                if ($holding->quantity <= 0) {
                    continue; // nothing to bring, and Collection refuses a line without copy
                }
                $legacyCopies += $holding->quantity;
                $printing = $byKey[self::key($holding->number).'|'.self::key($holding->rarity)] ?? null;
                if (null === $printing) {
                    $unmatched[] = new UnmatchedLine($holding->setCode, $holding->number, $holding->rarity, $holding->quantity, self::reason($state, $set, isset($byNumber[self::key($holding->number)])));
                    ++$setUnmatched;
                    continue;
                }
                $printingId = strtolower($printing->printingId);
                $lines[$printingId] ??= ['printingId' => $printingId, 'language' => self::LANGUAGE, 'quantity' => 0];
                $lines[$printingId]['quantity'] += $holding->quantity;
            }

            [$validated, $good] = $this->validateNames($cards[$code] ?? [], $byNumber, $dryRun);
            $insertedPrices = null === $set ? 0 : $this->importPrices($prices[$code] ?? [], $byKey, $set, $dryRun);

            if (null !== $set && null !== $legacySet->cardmarketExpansionId && true !== $this->queries->ask(new HasManualSetLink($set->id))) {
                if (!$dryRun) {
                    $this->commands->dispatch(new LinkSetToExpansion($set->id, $legacySet->cardmarketExpansionId));
                }
                $linked[] = $legacySet->code;
            }

            $partial[] = [
                'code' => $legacySet->code,
                'state' => $state,
                'legacy' => $legacyCopies,
                'unmatched' => $setUnmatched,
                'validated' => $validated,
                'good' => $good,
                'prices' => $insertedPrices,
                'printings' => array_values(array_unique(array_map(static fn (PrintingView $view): string => strtolower($view->printingId), array_values($byKey)))),
            ];
        }

        $importedByKey = $this->importedByKey($userId);
        [$linesImported, $linesAlreadyImported] = $this->importHoldings($userId, array_values($lines), $importedByKey, $dryRun);
        if (!$dryRun) {
            $importedByKey = $this->importedByKey($userId);
        } else {
            // What the import would bring: the lines not imported yet, added to those already imported.
            foreach ($lines as $line) {
                $importedByKey[$line['printingId'].'|'.$line['language']] ??= $line['quantity'];
            }
        }
        $importedByPrinting = [];
        foreach ($importedByKey as $key => $quantity) {
            $printingId = explode('|', $key, 2)[0];
            $importedByPrinting[$printingId] = ($importedByPrinting[$printingId] ?? 0) + $quantity;
        }

        if (!$dryRun && [] !== $readySetIds) {
            $this->asyncCommands->dispatchAsync(new RefreshPrices(self::GAME, $readySetIds));
        }

        $sets = array_map(static fn (array $set): SetReport => new SetReport(
            $set['code'],
            $set['state'],
            $set['legacy'],
            array_sum(array_map(static fn (string $printingId): int => $importedByPrinting[$printingId] ?? 0, $set['printings'])),
            $set['unmatched'],
            $set['validated'],
            $set['good'],
            $set['prices'],
        ), $partial);

        return new ImportReport($dryRun, $legacyUser, $sets, $unmatched, $linesImported, $linesAlreadyImported, $linked);
    }

    private function classeurUser(string $email): string
    {
        $user = $this->queries->ask(new FindUserByEmail($email));
        if (!$user instanceof UserView) {
            throw new ImportRefused("Inscris-toi d'abord sur le site avec cette adresse.");
        }
        if ('active' !== $user->status) {
            throw new ImportRefused("Confirme d'abord ton compte (lien reçu par e-mail).");
        }

        return $user->id;
    }

    /**
     * The identifier as stored in the old database: the one given (whatever its case), or the only account.
     */
    private function legacyUser(?string $wanted): string
    {
        $users = $this->source->users();
        if (null === $wanted) {
            if (1 === \count($users)) {
                return $users[0];
            }
            if ([] === $users) {
                throw new ImportRefused("L'ancienne base n'a aucun compte.");
            }

            throw new ImportRefused(\sprintf("L'ancienne base a plusieurs comptes : précise --legacy-user parmi %s.", implode(', ', $users)));
        }

        $wanted = trim($wanted);
        if (\in_array($wanted, $users, true)) {
            return $wanted;
        }
        $matches = array_values(array_filter($users, static fn (string $user): bool => mb_strtolower($user) === mb_strtolower($wanted)));
        if (1 === \count($matches)) {
            return $matches[0];
        }

        throw new ImportRefused(\sprintf("Pas de compte « %s » dans l'ancienne base (comptes : %s).", $wanted, implode(', ', $users)));
    }

    /**
     * The sets of the old site, plus any set code a holding refers to without its set (kept, to be reported).
     *
     * @param list<string> $holdingSets upper-case codes
     *
     * @return list<LegacySet>
     */
    private function legacySets(array $holdingSets): array
    {
        $sets = $this->source->sets();
        $known = array_map(static fn (LegacySet $set): string => self::key($set->code), $sets);
        foreach (array_diff($holdingSets, $known) as $code) {
            $sets[] = new LegacySet($code, $code, self::LANGUAGE, null);
        }

        return $sets;
    }

    /**
     * Finds the set in the catalogue (refreshing the list of sets once if needed) and loads its content now when
     * it is not ready. A dry run does neither.
     *
     * @return array{SetSummary|null, string} the set and its SetReport state
     */
    private function resolveSet(string $code, bool $dryRun, bool &$setListSynced): array
    {
        $set = $this->findSet($code);
        if (null === $set && !$dryRun && !$setListSynced) {
            $this->commands->dispatch(new SyncSetList(self::GAME));
            $setListSynced = true;
            $set = $this->findSet($code);
        }
        if (null === $set) {
            return [null, SetReport::MISSING];
        }
        if ('ready' === $set->status) {
            return [$set, SetReport::READY];
        }
        if ($dryRun) {
            return [$set, SetReport::TO_LOAD];
        }

        $this->commands->dispatch(new SyncSetNow($set->id));
        $set = $this->findSet($code) ?? $set;

        return [$set, 'ready' === $set->status ? SetReport::LOADED : SetReport::NOT_LOADED];
    }

    private function findSet(string $code): ?SetSummary
    {
        $set = $this->queries->ask(new FindSetByCode(self::GAME, $code));

        return $set instanceof SetSummary ? $set : null;
    }

    /**
     * @param list<LegacyCard>            $cards
     * @param array<string, PrintingView> $byNumber
     *
     * @return array{int, int} names validated, names already right
     */
    private function validateNames(array $cards, array $byNumber, bool $dryRun): array
    {
        $validated = 0;
        $good = 0;
        $done = [];
        foreach ($cards as $card) {
            $printing = $byNumber[self::key($card->number)] ?? null;
            if (null === $card->nameFr || null === $printing || isset($done[$printing->cardId])) {
                continue;
            }
            $done[$printing->cardId] = true;
            $changed = $dryRun
                ? ($printing->cardNames[self::LANGUAGE] ?? null) !== $card->nameFr
                : true === $this->commands->dispatch(new ValidateCardName($printing->cardId, self::LANGUAGE, $card->nameFr));
            $changed ? ++$validated : ++$good;
        }

        return [$validated, $good];
    }

    /**
     * @param list<LegacyPrice>           $prices
     * @param array<string, PrintingView> $byKey
     *
     * @return int prices inserted (dry run: prices matched)
     */
    private function importPrices(array $prices, array $byKey, SetSummary $set, bool $dryRun): int
    {
        $rows = [];
        foreach ($prices as $price) {
            $printing = $byKey[self::key($price->number).'|'.self::key($price->rarity)] ?? null;
            if (null === $printing) {
                continue;
            }
            $rows[] = [
                'printingId' => strtolower($printing->printingId),
                'setId' => $set->id,
                'game' => self::GAME,
                'date' => $price->date,
                'avg' => $price->avg,
                'low' => $price->low,
                'trend' => $price->trend,
                'avg1' => $price->avg1,
                'avg7' => $price->avg7,
                'avg30' => $price->avg30,
            ];
        }
        if ([] === $rows || $dryRun) {
            return \count($rows);
        }

        $result = $this->commands->dispatch(new ImportPriceHistory($rows));
        \assert($result instanceof ImportPriceHistoryResult);

        return $result->inserted;
    }

    /**
     * @param list<array{printingId: string, language: string, quantity: int}> $lines
     * @param array<string, int>                                               $importedByKey
     *
     * @return array{int, int} lines imported (dry run: to import), lines already imported
     *
     * @throws CollectionImportFailed
     */
    private function importHoldings(string $userId, array $lines, array $importedByKey, bool $dryRun): array
    {
        if ($dryRun) {
            $already = \count(array_filter($lines, static fn (array $line): bool => isset($importedByKey[$line['printingId'].'|'.$line['language']])));

            return [\count($lines) - $already, $already];
        }
        if ([] === $lines) {
            return [0, 0];
        }

        try {
            $result = $this->commands->dispatch(new ImportHoldings($userId, $lines));
        } catch (DomainException $refusal) {
            throw CollectionImportFailed::because($refusal);
        }
        \assert($result instanceof ImportResult);

        return [$result->imported, $result->skippedAlreadyImported];
    }

    /**
     * @return array<string, int> "printingId|language" => copies brought by the user's import batches
     */
    private function importedByKey(string $userId): array
    {
        /** @var list<HoldingView> $views */
        $views = $this->queries->ask(new GetImportedHoldings($userId));
        $quantities = [];
        foreach ($views as $view) {
            $quantities[strtolower($view->printingId).'|'.$view->language] = $view->quantity;
        }

        return $quantities;
    }

    private static function reason(string $state, ?SetSummary $set, bool $numberExists): string
    {
        return match ($state) {
            SetReport::MISSING => 'extension absente du catalogue',
            SetReport::TO_LOAD => 'extension à charger',
            SetReport::NOT_LOADED => \sprintf('extension non chargée, statut %s', $set->status ?? 'inconnu'),
            default => $numberExists ? 'rareté absente' : 'numéro absent',
        };
    }

    /**
     * @template T of LegacyHolding|LegacyCard|LegacyPrice
     *
     * @param list<T> $rows
     *
     * @return array<string, list<T>> by upper-case set code
     */
    private static function bySet(array $rows): array
    {
        $bySet = [];
        foreach ($rows as $row) {
            $bySet[self::key($row->setCode)][] = $row;
        }

        return $bySet;
    }

    /**
     * Upper case without spaces: how numbers, rarity and set codes are compared.
     */
    private static function key(string $value): string
    {
        return strtoupper((string) preg_replace('/\s+/', '', $value));
    }
}
