<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Application;

use App\Catalog\Application\Query\ListPricedSets;
use App\Catalog\Application\Query\ListPricedSetsHandler;
use App\Catalog\Application\Query\PricedSetView;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;
use App\Catalog\Domain\SetOrigin;
use App\Tests\Catalog\InMemory\InMemorySetRepository;
use PHPUnit\Framework\TestCase;

final class ListPricedSetsHandlerTest extends TestCase
{
    public function test_only_tracked_and_ready_sets_are_listed_and_filtered_by_game(): void
    {
        $sets = new InMemorySetRepository();
        $now = new \DateTimeImmutable('2026-01-01 00:00:00+00:00');
        $make = static function (string $game, string $code, bool $enabled, bool $ready) use ($sets, $now): Set {
            $set = Set::list(SetId::generate(), GameCode::fromString($game), $code, $code, null, 1, 'ref', $now);
            $set->enable($enabled);
            if ($ready) {
                $set->markQueued($now);
                $set->markSyncing($now);
                $set->markReady($now);
            }
            $sets->save($set);

            return $set;
        };
        $tracked = $make('yugioh', 'MAMO', true, true);
        $make('yugioh', 'NOTREADY', true, false);
        $make('yugioh', 'UNTRACKED', false, true);
        $magic = $make('magic', 'MM1', true, true);
        $handler = new ListPricedSetsHandler($sets);

        self::assertEquals([new PricedSetView($tracked->id()->toString(), 'yugioh', 'MAMO')], $handler(new ListPricedSets('yugioh')));
        self::assertEqualsCanonicalizing(
            [new PricedSetView($tracked->id()->toString(), 'yugioh', 'MAMO'), new PricedSetView($magic->id()->toString(), 'magic', 'MM1')],
            $handler(new ListPricedSets()),
        );
        self::assertSame([], $handler(new ListPricedSets('nope')));
    }

    public function test_a_set_added_on_demand_gives_its_region(): void
    {
        $sets = new InMemorySetRepository();
        $now = new \DateTimeImmutable('2026-01-01 00:00:00+00:00');
        $set = Set::addOnDemand(SetId::generate(), GameCode::fromString('yugioh'), SetOrigin::Yugipedia, 'SK2-JP', 'SK2', 'jp', 'Structure Deck: Kaiba Volume 2', null, 57, 'ref', $now);
        $set->enable(true);
        $set->markQueued($now);
        $set->markSyncing($now);
        $set->markReady($now);
        $sets->save($set);

        self::assertEquals([new PricedSetView($set->id()->toString(), 'yugioh', 'SK2-JP', 'JP')], (new ListPricedSetsHandler($sets))(new ListPricedSets('yugioh')));
    }
}
