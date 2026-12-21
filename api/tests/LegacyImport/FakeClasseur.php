<?php

declare(strict_types=1);

namespace App\Tests\LegacyImport;

use App\Catalog\Application\Command\SyncSetList;
use App\Catalog\Application\Command\SyncSetListResult;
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
use App\Pricing\Application\Command\ImportPriceHistory;
use App\Pricing\Application\Command\ImportPriceHistoryResult;
use App\Pricing\Application\Command\LinkSetToExpansion;
use App\Pricing\Application\Query\HasManualSetLink;
use App\Shared\Application\AsyncCommandBus;
use App\Shared\Application\CommandBus;
use App\Shared\Application\QueryBus;

/**
 * The other contexts of Classeur as the import sees them through the buses: a small in-memory world that answers
 * the contract queries and applies the contract commands with their documented behaviour (idempotent follow,
 * import skipped when already imported, price kept when present, validated name), and records every command.
 */
final class FakeClasseur implements CommandBus, QueryBus, AsyncCommandBus
{
    /** @var list<object> commands dispatched synchronously, in order */
    public array $dispatched = [];
    /** @var list<object> commands queued */
    public array $queued = [];
    /** @var array<string, true> "userId|setId" of the sets followed */
    public array $followed = [];
    /** @var array<string, int> "printingId|language" => copies imported */
    public array $imported = [];
    /** @var array<string, array<string, mixed>> "printingId|date" => row */
    public array $prices = [];
    /** @var array<string, int> set id => manual expansion */
    public array $manualLinks = [];
    /** Thrown by the next ImportHoldings, as the real handler does for a refused import (all or nothing). */
    public ?\Throwable $failImportWith = null;
    /** @var array<string, string> card id => current French name */
    public array $frenchNames = [];

    /** @var array<string, UserView> by lower-case e-mail */
    private array $users = [];
    /** @var array<string, SetSummary> by upper-case code */
    private array $sets = [];
    /** @var array<string, SetSummary> sets the next SyncSetList brings, by upper-case code */
    private array $listedBySync = [];
    /** @var array<string, list<array{string, string, string, string}>> set id => [printingId, cardId, number, rarity] */
    private array $content = [];
    /** @var array<string, list<array{string, string, string, string}>> content of listed sets, loaded by SyncSetNow */
    private array $contentOnSync = [];

    public function addUser(string $id, string $email, string $status = 'active'): self
    {
        $this->users[strtolower($email)] = new UserView($id, strtolower($email), 'Jean', ['ROLE_USER'], $status, '2026-12-01T10:00:00+00:00', null);

        return $this;
    }

    /**
     * @param list<array{string, string, string, string, string}> $printings [printingId, cardId, number, rarity, current French name]
     */
    public function addSet(string $id, string $code, string $status, array $printings, bool $onlyAfterSetListSync = false): self
    {
        $summary = new SetSummary($id, 'yugioh', $code, 'Set '.$code, '2026-01-01', \count($printings), $status);
        if ($onlyAfterSetListSync) {
            $this->listedBySync[strtoupper($code)] = $summary;
        } else {
            $this->sets[strtoupper($code)] = $summary;
        }
        $content = [];
        foreach ($printings as [$printingId, $cardId, $number, $rarity, $frenchName]) {
            $content[] = [$printingId, $cardId, $number, $rarity];
            $this->frenchNames[$cardId] = $frenchName;
        }
        if ('ready' === $status) {
            $this->content[$id] = $content;
        } else {
            $this->contentOnSync[$id] = $content;
        }

        return $this;
    }

    public function status(string $code): ?string
    {
        return ($this->sets[strtoupper($code)] ?? null)?->status;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return list<T>
     */
    public function dispatchedOf(string $class): array
    {
        return array_values(array_filter($this->dispatched, static fn (object $command): bool => $command instanceof $class));
    }

    #[\Override]
    public function dispatch(object $command): mixed
    {
        $this->dispatched[] = $command;

        return match (true) {
            $command instanceof SyncSetList => $this->syncSetList(),
            $command instanceof SyncSetNow => $this->syncSetNow($command->setId),
            $command instanceof FollowSet => $this->followed[$command->userId.'|'.$command->setId] = true,
            $command instanceof ValidateCardName => $this->validate($command),
            $command instanceof ImportHoldings => $this->importHoldings($command),
            $command instanceof ImportPriceHistory => $this->importPrices($command),
            $command instanceof LinkSetToExpansion => $this->manualLinks[$command->setId] = $command->expansionId,
            default => throw new \LogicException('Unexpected command '.$command::class),
        };
    }

    #[\Override]
    public function dispatchAsync(object $command): void
    {
        $this->queued[] = $command;
    }

    #[\Override]
    public function ask(object $query): mixed
    {
        return match (true) {
            $query instanceof FindUserByEmail => $this->users[strtolower(trim($query->email))] ?? null,
            $query instanceof FindSetByCode => 'yugioh' === $query->game ? $this->sets[strtoupper(trim($query->code))] ?? null : null,
            $query instanceof GetSetPrintings => $this->printings($query->setId),
            $query instanceof GetImportedHoldings => $this->importedHoldings(),
            $query instanceof HasManualSetLink => isset($this->manualLinks[$query->setId]),
            default => throw new \LogicException('Unexpected query '.$query::class),
        };
    }

    private function syncSetList(): SyncSetListResult
    {
        $created = \count($this->listedBySync);
        $this->sets += $this->listedBySync;
        $this->listedBySync = [];

        return new SyncSetListResult($created, 0, 0);
    }

    private function syncSetNow(string $setId): null
    {
        foreach ($this->sets as $code => $set) {
            if ($set->id === $setId && isset($this->contentOnSync[$setId])) {
                $this->sets[$code] = new SetSummary($set->id, $set->game, $set->code, $set->name, $set->releaseDate, $set->declaredCardCount, 'ready');
                $this->content[$setId] = $this->contentOnSync[$setId];
            }
        }

        return null;
    }

    private function validate(ValidateCardName $command): bool
    {
        \assert('fr' === $command->language);
        $changed = ($this->frenchNames[$command->cardId] ?? null) !== $command->name;
        $this->frenchNames[$command->cardId] = $command->name;

        return $changed;
    }

    private function importHoldings(ImportHoldings $command): ImportResult
    {
        if (null !== $this->failImportWith) {
            throw $this->failImportWith;
        }
        $known = [];
        foreach ($this->content as $printings) {
            foreach ($printings as [$printingId]) {
                $known[$printingId] = true;
            }
        }
        $new = [];
        foreach ($command->lines as $line) {
            // The real handler refuses the whole call for these: the import must filter them out.
            if ($line['quantity'] <= 0 || !isset($known[$line['printingId']])) {
                throw new \LogicException('Invalid import line.');
            }
            $key = $line['printingId'].'|'.$line['language'];
            if (!isset($this->imported[$key])) {
                $new[$key] = $line['quantity'];
            }
        }
        $this->imported += $new;

        return new ImportResult(\count($new), \count($command->lines) - \count($new));
    }

    private function importPrices(ImportPriceHistory $command): ImportPriceHistoryResult
    {
        $inserted = 0;
        foreach ($command->rows as $row) {
            $key = $row['printingId'].'|'.$row['date'];
            if (!isset($this->prices[$key])) {
                $this->prices[$key] = $row;
                ++$inserted;
            }
        }

        return new ImportPriceHistoryResult($inserted, \count($command->rows) - $inserted);
    }

    /**
     * @return list<PrintingView>
     */
    private function printings(string $setId): array
    {
        $set = null;
        foreach ($this->sets as $candidate) {
            if ($candidate->id === $setId) {
                $set = $candidate;
            }
        }
        if (null === $set) {
            return [];
        }

        return array_map(fn (array $printing): PrintingView => new PrintingView(
            $printing[0],
            $printing[1],
            $set->id,
            'yugioh',
            $set->code,
            $set->name,
            $printing[2],
            ['en' => 'Card '.$printing[2], 'fr' => $this->frenchNames[$printing[1]]],
            $printing[3],
            $printing[3],
            $printing[3],
            'normal',
            1,
        ), $this->content[$setId] ?? []);
    }

    /**
     * @return list<HoldingView>
     */
    private function importedHoldings(): array
    {
        $views = [];
        foreach ($this->imported as $key => $quantity) {
            [$printingId, $language] = explode('|', $key);
            $views[] = new HoldingView($printingId, $language, $quantity);
        }

        return $views;
    }
}
