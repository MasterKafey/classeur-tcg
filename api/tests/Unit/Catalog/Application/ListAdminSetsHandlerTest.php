<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Application;

use App\Catalog\Application\Query\AdminSetView;
use App\Catalog\Application\Query\ListAdminSets;
use App\Catalog\Application\Query\ListAdminSetsHandler;
use App\Catalog\Domain\Exception\GameNotFound;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;
use App\Catalog\Domain\SyncError;
use App\Catalog\Infrastructure\Game\TaggedGameRegistry;
use App\Tests\Catalog\FakeGameModule;
use App\Tests\Catalog\InMemory\InMemorySetDemandRepository;
use App\Tests\Catalog\InMemory\InMemorySetDemandStore;
use App\Tests\Catalog\InMemory\InMemorySetRepository;
use PHPUnit\Framework\TestCase;

final class ListAdminSetsHandlerTest extends TestCase
{
    private const NOW = '2026-01-01 00:00:00+00:00';

    private InMemorySetRepository $sets;
    private InMemorySetDemandRepository $demands;
    private ListAdminSetsHandler $handler;

    protected function setUp(): void
    {
        $store = new InMemorySetDemandStore();
        $this->sets = new InMemorySetRepository($store);
        $this->demands = new InMemorySetDemandRepository($store);
        $this->handler = new ListAdminSetsHandler(new TaggedGameRegistry([new FakeGameModule()]), $this->sets);
    }

    private function set(string $code, string $name, ?string $release): Set
    {
        $set = Set::list(SetId::generate(), GameCode::fromString('yugioh'), $code, $name, null === $release ? null : new \DateTimeImmutable($release), 10, 'ref', new \DateTimeImmutable(self::NOW));
        $this->sets->save($set);

        return $set;
    }

    public function test_without_query_lists_followed_or_enabled_sets_with_every_field(): void
    {
        $failed = $this->set('FAIL', 'Failed Set', '2024-05-06');
        $failed->markSyncing(new \DateTimeImmutable(self::NOW));
        $failed->markFailed(SyncError::SourceUnavailable, new \DateTimeImmutable(self::NOW));
        $this->demands->add('u1', $failed->id());
        $this->demands->add('u2', $failed->id());
        $ready = $this->set('RDY', 'Ready Set', '2025-01-01');
        $ready->markSyncing(new \DateTimeImmutable(self::NOW));
        $ready->markReady(new \DateTimeImmutable('2026-02-03 04:05:06+00:00'));
        $ready->enable(true);
        $this->set('NONE', 'Nobody', '2026-01-01');

        $result = ($this->handler)(new ListAdminSets('yugioh', null));

        self::assertEquals([
            new AdminSetView($ready->id()->toString(), 'RDY', 'Ready Set', '2025-01-01', 'ready', true, 0, '2026-02-03T04:05:06+00:00', null),
            new AdminSetView($failed->id()->toString(), 'FAIL', 'Failed Set', '2024-05-06', 'failed', false, 2, null, SyncError::SourceUnavailable->value),
        ], $result);
    }

    public function test_query_searches_every_set_by_code_or_name(): void
    {
        $this->set('MAMO', 'Magnificent Mavens', '2024-02-02');
        $this->set('OLD', 'Unrelated', '2020-01-01');

        self::assertSame(['MAMO'], array_map(static fn (AdminSetView $v): string => $v->code, ($this->handler)(new ListAdminSets('yugioh', ' mam '))));
        self::assertSame([], ($this->handler)(new ListAdminSets('yugioh', 'zzz')));
    }

    public function test_blank_query_is_the_default_list(): void
    {
        $this->set('MAMO', 'Magnificent Mavens', '2024-02-02');

        self::assertSame([], ($this->handler)(new ListAdminSets('yugioh', '  ')));
    }

    public function test_unknown_game_is_refused(): void
    {
        $this->expectException(GameNotFound::class);
        ($this->handler)(new ListAdminSets('pokemon', null));
    }
}
