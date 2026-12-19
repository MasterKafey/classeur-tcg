<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Application;

use App\Catalog\Application\Query\GetSetSummaries;
use App\Catalog\Application\Query\GetSetSummariesHandler;
use App\Catalog\Application\Query\SetSummary;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;
use App\Tests\Catalog\DetachedSetRepository;
use App\Tests\Catalog\InMemory\InMemorySetRepository;
use PHPUnit\Framework\TestCase;

final class GetSetSummariesHandlerTest extends TestCase
{
    public function test_summaries_of_known_sets_in_the_order_asked(): void
    {
        $sets = new InMemorySetRepository();
        $a = Set::list(SetId::generate(), GameCode::fromString('yugioh'), 'AAA', 'First', new \DateTimeImmutable('2020-05-06'), 3, 'ref', new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $b = Set::list(SetId::generate(), GameCode::fromString('magic'), 'BBB', 'Second', null, 4, 'ref', new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $sets->save($a);
        $sets->save($b);

        $result = (new GetSetSummariesHandler($sets))(new GetSetSummaries([
            $b->id()->toString(),
            SetId::generate()->toString(),
            'garbage',
            strtoupper($a->id()->toString()),
            $b->id()->toString(),
        ]));

        self::assertEquals([
            new SetSummary($b->id()->toString(), 'magic', 'BBB', 'Second', null, 4, 'listed'),
            new SetSummary($a->id()->toString(), 'yugioh', 'AAA', 'First', '2020-05-06', 3, 'listed'),
        ], $result);
    }

    public function test_the_sets_are_loaded_with_one_query(): void
    {
        $sets = new DetachedSetRepository();
        $ids = [];
        foreach (['AAA', 'BBB', 'CCC'] as $code) {
            $set = Set::list(SetId::generate(), GameCode::fromString('yugioh'), $code, $code, null, 1, 'ref', new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
            $sets->seed($set);
            $ids[] = $set->id()->toString();
        }

        $result = (new GetSetSummariesHandler($sets))(new GetSetSummaries(array_merge($ids, ['garbage', $ids[0]])));

        self::assertSame(['AAA', 'BBB', 'CCC'], array_map(static fn (SetSummary $summary): string => $summary->code, $result));
        self::assertCount(1, $sets->ofIdsCalls, 'one query for all the ids');
        self::assertSame(0, $sets->gets, 'never one query per id');
    }

    public function test_no_id_no_summary(): void
    {
        self::assertSame([], (new GetSetSummariesHandler(new InMemorySetRepository()))(new GetSetSummaries([])));
    }
}
