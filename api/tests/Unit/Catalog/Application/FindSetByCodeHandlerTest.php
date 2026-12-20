<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Application;

use App\Catalog\Application\Query\FindSetByCode;
use App\Catalog\Application\Query\FindSetByCodeHandler;
use App\Catalog\Application\Query\SetSummary;
use App\Catalog\Domain\Exception\GameNotFound;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;
use App\Tests\Catalog\InMemory\InMemorySetRepository;
use PHPUnit\Framework\TestCase;

final class FindSetByCodeHandlerTest extends TestCase
{
    private InMemorySetRepository $sets;
    private FindSetByCodeHandler $handler;

    protected function setUp(): void
    {
        $this->sets = new InMemorySetRepository();
        $this->handler = new FindSetByCodeHandler($this->sets);
    }

    public function test_a_known_set_is_found(): void
    {
        $set = Set::list(SetId::generate(), GameCode::fromString('yugioh'), 'MAMO', 'Magnificent Mavens', new \DateTimeImmutable('2022-11-17'), 100, 'ref', new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $this->sets->save($set);

        $found = ($this->handler)(new FindSetByCode('yugioh', 'MAMO'));

        self::assertEquals(new SetSummary($set->id()->toString(), 'yugioh', 'MAMO', 'Magnificent Mavens', '2022-11-17', 100, 'listed'), $found);
    }

    public function test_an_unknown_set_is_null(): void
    {
        $this->sets->save(Set::list(SetId::generate(), GameCode::fromString('yugioh'), 'MAMO', 'Magnificent Mavens', null, 100, 'ref', new \DateTimeImmutable('2026-01-01 00:00:00+00:00')));

        self::assertNull(($this->handler)(new FindSetByCode('yugioh', 'LOB')));
        self::assertNull(($this->handler)(new FindSetByCode('other', 'MAMO')));
    }

    public function test_the_code_is_case_insensitive(): void
    {
        $set = Set::list(SetId::generate(), GameCode::fromString('yugioh'), 'LC06', 'Legendary Collection', null, 10, 'ref', new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
        $this->sets->save($set);

        self::assertSame($set->id()->toString(), ($this->handler)(new FindSetByCode('yugioh', ' lc06 '))?->id);
    }

    public function test_a_malformed_game_is_not_found(): void
    {
        $this->expectException(GameNotFound::class);
        ($this->handler)(new FindSetByCode('Not a game!', 'MAMO'));
    }
}
