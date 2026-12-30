<?php

declare(strict_types=1);

namespace App\Tests\Catalog;

use App\Catalog\Application\Exception\ImageUnavailable;
use App\Catalog\Application\Port\OnDemandSetSources;
use App\Catalog\Domain\Exception\CatalogSourceUnavailable;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Port\OnDemandSet;
use App\Catalog\Domain\Port\OnDemandSetSource;
use App\Catalog\Domain\Port\SourceCard;
use App\Catalog\Domain\SetOrigin;

/**
 * An on-demand set source held in memory (Yu-Gi-Oh! and Yugipedia by default), and the registry that offers it.
 */
final class FakeOnDemandSetSource implements OnDemandSetSource, OnDemandSetSources
{
    /** @var array<string, list<string>> query => references found */
    public array $queries = [];

    /** @var array<string, OnDemandSet> reference => set */
    public array $sets = [];

    /** @var array<string, list<SourceCard>> reference => cards */
    public array $cards = [];

    /** @var array<string, array<string, array<string, string>>> reference => number => rarity => URL */
    public array $images = [];

    public bool $unavailable = false;

    /** @var list<string> */
    public array $lookedUp = [];

    public function __construct(private readonly string $game = 'yugioh')
    {
    }

    public function withSet(OnDemandSet $set, string ...$queries): self
    {
        $this->sets[$set->reference] = $set;
        foreach ($queries as $query) {
            $this->queries[$query][] = $set->reference;
        }

        return $this;
    }

    public static function set(string $reference, string $code, int $cardCount = 57, ?string $region = 'JP', string $name = 'Structure Deck: Kaiba Volume 2'): OnDemandSet
    {
        return new OnDemandSet($reference, $name, $name, $code, $region, $cardCount, new \DateTimeImmutable('2003-12-11'));
    }

    public function origin(): SetOrigin
    {
        return SetOrigin::Yugipedia;
    }

    public function lookUp(string $query): array
    {
        $this->lookedUp[] = $query;
        $this->failIfUnavailable();

        return array_map(fn (string $reference): OnDemandSet => $this->sets[$reference], $this->queries[$query] ?? []);
    }

    public function find(string $reference): ?OnDemandSet
    {
        $this->failIfUnavailable();

        return $this->sets[$reference] ?? null;
    }

    public function fetchSet(string $reference, string $printedCode): array
    {
        $this->failIfUnavailable();

        return $this->cards[$reference] ?? [];
    }

    public function imageUrls(string $reference, string $number): array
    {
        if ($this->unavailable) {
            throw new ImageUnavailable('down');
        }

        return $this->images[$reference][$number] ?? [];
    }

    public function forGame(GameCode $game): ?OnDemandSetSource
    {
        return $game->toString() === $this->game ? $this : null;
    }

    public function of(GameCode $game, SetOrigin $origin): ?OnDemandSetSource
    {
        return SetOrigin::Yugipedia === $origin ? $this->forGame($game) : null;
    }

    private function failIfUnavailable(): void
    {
        if ($this->unavailable) {
            throw new CatalogSourceUnavailable('down');
        }
    }
}
