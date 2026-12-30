<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Application;

use App\Catalog\Application\Query\SearchSets;
use App\Catalog\Application\Query\SearchSetsHandler;
use App\Catalog\Application\Query\SetSummary;
use App\Catalog\Domain\Exception\GameNotFound;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;
use App\Catalog\Infrastructure\Game\TaggedGameRegistry;
use App\Tests\Catalog\FakeGameModule;
use App\Tests\Catalog\InMemory\InMemorySetRepository;
use PHPUnit\Framework\TestCase;

final class SearchSetsHandlerTest extends TestCase
{
    private InMemorySetRepository $sets;
    private SearchSetsHandler $handler;

    protected function setUp(): void
    {
        $this->sets = new InMemorySetRepository();
        $this->handler = new SearchSetsHandler(new TaggedGameRegistry([new FakeGameModule()]), $this->sets);
    }

    public function test_search_returns_summaries_best_match_first(): void
    {
        $game = GameCode::fromString('yugioh');
        $mamo = Set::list(SetId::generate(), $game, 'MAMO', 'Magnificent Mavens', new \DateTimeImmutable('2022-11-17'), 100, 'ref', new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $mamo->markQueued(new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $this->sets->save($mamo);
        $this->sets->save(Set::list(SetId::generate(), $game, 'MAZE', 'Maze of Memories', null, 60, 'ref', new \DateTimeImmutable('2026-01-01 00:00:00+00:00')));
        $this->sets->save(Set::list(SetId::generate(), $game, 'LOB', 'Legend of Blue Eyes', null, 126, 'ref', new \DateTimeImmutable('2026-01-01 00:00:00+00:00')));

        $result = ($this->handler)(new SearchSets('yugioh', 'mamo'));

        self::assertEquals([new SetSummary($mamo->id()->toString(), 'yugioh', 'MAMO', 'Magnificent Mavens', '2022-11-17', 100, 'queued')], $result->sets);
        self::assertFalse($result->hasMore);
        self::assertSame(['MAMO', 'MAZE'], array_map(static fn (SetSummary $s): string => $s->code, ($this->handler)(new SearchSets('yugioh', 'ma'))->sets));
    }

    public function test_pages_of_25_sets_saying_whether_more_follow(): void
    {
        $game = GameCode::fromString('yugioh');
        for ($i = 0; $i < 30; ++$i) {
            $this->sets->save(Set::list(SetId::generate(), $game, 'S'.$i, 'Set '.$i, null, 1, 'ref', new \DateTimeImmutable('2026-01-01 00:00:00+00:00')));
        }

        foreach (['', 'set'] as $q) {
            $first = ($this->handler)(new SearchSets('yugioh', $q));
            self::assertCount(25, $first->sets);
            self::assertTrue($first->hasMore);
            $last = ($this->handler)(new SearchSets('yugioh', $q, 25));
            self::assertCount(5, $last->sets);
            self::assertFalse($last->hasMore);
        }
    }

    public function test_unknown_or_invalid_game_is_refused(): void
    {
        try {
            ($this->handler)(new SearchSets('pokemon', ''));
            self::fail('expected GameNotFound');
        } catch (GameNotFound) {
        }

        $this->expectException(GameNotFound::class);
        ($this->handler)(new SearchSets('NOT A GAME', ''));
    }
}
