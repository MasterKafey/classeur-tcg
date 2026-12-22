<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Application;

use App\Catalog\Application\Query\ListGames;
use App\Catalog\Application\Query\ListGamesHandler;
use App\Catalog\Infrastructure\Game\TaggedGameRegistry;
use App\Tests\Catalog\FakeGameModule;
use PHPUnit\Framework\TestCase;

final class ListGamesHandlerTest extends TestCase
{
    public function test_lists_the_declared_games(): void
    {
        $registry = new TaggedGameRegistry([new FakeGameModule(), new FakeGameModule('magic', 'Magic: The Gathering')]);

        self::assertSame(
            [['code' => 'yugioh', 'name' => 'Yu-Gi-Oh!'], ['code' => 'magic', 'name' => 'Magic: The Gathering']],
            (new ListGamesHandler($registry))(new ListGames()),
        );
    }
}
