<?php

declare(strict_types=1);

namespace App\Tests\Unit\Collection\Application;

use App\Catalog\Application\Query\SetSummary;
use App\Collection\Application\Query\FollowedSetView;
use App\Collection\Application\Query\ListFollowedSets;
use App\Collection\Application\Query\ListFollowedSetsHandler;
use App\Collection\Domain\FollowedSet;
use App\Tests\Collection\InMemory\InMemoryFollowedSetRepository;
use App\Tests\Collection\StubSummariesQueryBus;
use PHPUnit\Framework\TestCase;

final class ListFollowedSetsHandlerTest extends TestCase
{
    private const ALICE = '0190a000-0000-7000-8000-000000000001';
    private const BOB = '0190a000-0000-7000-8000-000000000002';

    public function test_list_followed_sets_shows_status_of_each_set_sorted_by_name(): void
    {
        $summaries = [
            'a' => new SetSummary('a', 'yugioh', 'ZZZ', 'beta', null, 10, 'ready'),
            'b' => new SetSummary('b', 'yugioh', 'BBB', 'Alpha', '2026-01-16', 20, 'queued'),
            'c' => new SetSummary('c', 'yugioh', 'AAA', 'alpha', null, 30, 'failed'),
            'd' => new SetSummary('d', 'yugioh', 'DDD', 'Gamma', null, 40, 'syncing'),
        ];
        $followed = new InMemoryFollowedSetRepository();
        $followed->add(new FollowedSet(self::ALICE, 'a', new \DateTimeImmutable('2026-02-01 10:00:00+00:00')));
        $followed->add(new FollowedSet(self::ALICE, 'b', new \DateTimeImmutable('2026-02-02 10:00:00+00:00')));
        $followed->add(new FollowedSet(self::ALICE, 'c', new \DateTimeImmutable('2026-02-03 10:00:00+00:00')));
        $followed->add(new FollowedSet(self::ALICE, 'gone', new \DateTimeImmutable('2026-02-04 10:00:00+00:00')));
        $followed->add(new FollowedSet(self::BOB, 'd', new \DateTimeImmutable('2026-02-05 10:00:00+00:00')));

        $views = (new ListFollowedSetsHandler($followed, new StubSummariesQueryBus($summaries)))(new ListFollowedSets(self::ALICE));

        // Same name ignoring case: stable by code (AAA before BBB).
        self::assertEquals([
            new FollowedSetView($summaries['c'], '2026-02-03T10:00:00+00:00'),
            new FollowedSetView($summaries['b'], '2026-02-02T10:00:00+00:00'),
            new FollowedSetView($summaries['a'], '2026-02-01T10:00:00+00:00'),
        ], $views);
    }

    public function test_accented_names_are_compared_ignoring_case(): void
    {
        $summaries = [
            'x' => new SetSummary('x', 'yugioh', 'XXX', "\u{C9}b", null, 1, 'ready'),
            'y' => new SetSummary('y', 'yugioh', 'YYY', "\u{E9}a", null, 1, 'ready'),
        ];
        $followed = new InMemoryFollowedSetRepository();
        $followed->add(new FollowedSet(self::ALICE, 'x', new \DateTimeImmutable('2026-02-01 10:00:00+00:00')));
        $followed->add(new FollowedSet(self::ALICE, 'y', new \DateTimeImmutable('2026-02-01 10:00:00+00:00')));

        $views = (new ListFollowedSetsHandler($followed, new StubSummariesQueryBus($summaries)))(new ListFollowedSets(self::ALICE));

        self::assertSame(['y', 'x'], array_map(static fn (FollowedSetView $view): string => $view->set->id, $views));
    }

    public function test_nothing_followed_is_an_empty_list(): void
    {
        $handler = new ListFollowedSetsHandler(new InMemoryFollowedSetRepository(), new StubSummariesQueryBus());

        self::assertSame([], $handler(new ListFollowedSets(self::ALICE)));
    }
}
