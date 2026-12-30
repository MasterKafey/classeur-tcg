<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Application;

use App\Catalog\Application\Command\AddOnDemandSet;
use App\Catalog\Application\Command\AddOnDemandSetHandler;
use App\Catalog\Application\Command\SyncSetContent;
use App\Catalog\Application\Exception\OnDemandSetExists;
use App\Catalog\Application\Exception\OnDemandSetNotFound;
use App\Catalog\Application\Exception\OnDemandSetRefused;
use App\Catalog\Domain\Exception\CatalogSourceUnavailable;
use App\Catalog\Domain\Exception\GameNotFound;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;
use App\Catalog\Domain\SetOrigin;
use App\Catalog\Domain\SetStatus;
use App\Tests\Catalog\FakeOnDemandSetSource;
use App\Tests\Catalog\InMemory\InMemorySetRepository;
use App\Tests\Catalog\SpyCatalogLogger;
use App\Tests\Shared\FrozenClock;
use App\Tests\Shared\SpyAsyncCommandBus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AddOnDemandSetHandlerTest extends TestCase
{
    private const SK2 = 'Set Card Lists:Structure Deck: Kaiba Volume 2 (OCG-JP)';
    private const BCTK = 'Set Card Lists:Battle City Tournament Kit (TCG-EN)';

    private InMemorySetRepository $sets;
    private FakeOnDemandSetSource $source;
    private SpyAsyncCommandBus $bus;
    private AddOnDemandSetHandler $handler;

    protected function setUp(): void
    {
        $this->sets = new InMemorySetRepository();
        $this->source = new FakeOnDemandSetSource();
        $this->bus = new SpyAsyncCommandBus();
        $this->handler = new AddOnDemandSetHandler($this->sets, $this->source, $this->bus, new FrozenClock('2026-12-30 10:00:00+00:00'), new SpyCatalogLogger());
    }

    public function test_adds_the_set_under_its_printed_code_and_queues_its_content(): void
    {
        $this->source->withSet(FakeOnDemandSetSource::set(self::SK2, 'SK2'));

        $id = ($this->handler)(new AddOnDemandSet('yugioh', self::SK2));

        $set = $this->sets->get(SetId::fromString($id));
        self::assertSame('SK2', $set->code());
        self::assertSame('SK2', $set->printedCode());
        self::assertSame(SetOrigin::Yugipedia, $set->origin());
        self::assertSame('JP', $set->region());
        self::assertSame('Structure Deck: Kaiba Volume 2', $set->name());
        self::assertSame(57, $set->declaredCardCount());
        self::assertSame(self::SK2, $set->sourceRef());
        self::assertSame('2003-12-11', $set->releaseDate()?->format('Y-m-d'));
        self::assertSame(SetStatus::Queued, $set->status());
        self::assertEquals([new SyncSetContent($id)], $this->bus->dispatched);
    }

    public function test_a_code_already_held_gets_a_code_of_its_own_and_keeps_the_printed_one(): void
    {
        $this->sets->save($this->listed('TKN4', 'Some promotional cards'));
        $this->source->withSet(FakeOnDemandSetSource::set(self::BCTK, 'TKN4', 7, 'EN', 'Battle City Tournament Kit'));
        $other = 'Set Card Lists:Yu-Gi-Oh! Day January 2014 promotional card (TCG-EN)';
        $this->source->withSet(FakeOnDemandSetSource::set($other, 'TKN4', 1, 'EN', 'Yu-Gi-Oh! Day January 2014 promotional card'));

        $first = $this->sets->get(SetId::fromString(($this->handler)(new AddOnDemandSet('yugioh', self::BCTK))));
        $second = $this->sets->get(SetId::fromString(($this->handler)(new AddOnDemandSet('yugioh', $other))));

        self::assertSame(['TKN4-2', 'TKN4'], [$first->code(), $first->printedCode()]);
        self::assertSame(['TKN4-3', 'TKN4'], [$second->code(), $second->printedCode()]);
    }

    public function test_a_japanese_set_whose_code_is_held_is_stored_with_its_region(): void
    {
        $this->sets->save($this->listed('SK2', 'Another SK2'));
        $this->source->withSet(FakeOnDemandSetSource::set(self::SK2, 'SK2'));

        $set = $this->sets->get(SetId::fromString(($this->handler)(new AddOnDemandSet('yugioh', self::SK2))));

        self::assertSame(['SK2-JP', 'SK2'], [$set->code(), $set->printedCode()]);
    }

    public function test_the_same_page_twice_is_refused_with_the_set_already_added(): void
    {
        $this->source->withSet(FakeOnDemandSetSource::set(self::SK2, 'SK2'));
        $id = ($this->handler)(new AddOnDemandSet('yugioh', self::SK2));

        try {
            ($this->handler)(new AddOnDemandSet('yugioh', self::SK2));
            self::fail('a second set was added');
        } catch (OnDemandSetExists $e) {
            self::assertSame($id, $e->setId);
        }
        self::assertCount(1, $this->sets->ofGame(GameCode::fromString('yugioh')));
    }

    public function test_a_set_of_the_game_source_with_the_same_code_and_name_is_the_same_set(): void
    {
        $listed = $this->listed('TKN4', 'Battle City Tournament Kit');
        $this->sets->save($listed);
        $this->source->withSet(FakeOnDemandSetSource::set(self::BCTK, 'TKN4', 7, 'EN', 'Battle City Tournament Kit'));

        try {
            ($this->handler)(new AddOnDemandSet('yugioh', self::BCTK));
            self::fail('a duplicate was added');
        } catch (OnDemandSetExists $e) {
            self::assertSame($listed->id()->toString(), $e->setId);
        }
    }

    public function test_an_unknown_reference_is_not_found(): void
    {
        $this->expectException(OnDemandSetNotFound::class);

        ($this->handler)(new AddOnDemandSet('yugioh', 'Set Card Lists:Nothing (TCG-EN)'));
    }

    public function test_a_game_without_on_demand_source_is_not_found(): void
    {
        $this->expectException(GameNotFound::class);

        ($this->handler)(new AddOnDemandSet('magic', self::SK2));
    }

    /**
     * @return iterable<string, array{int, string, string}>
     */
    public static function refusals(): iterable
    {
        yield 'too many cards' => [1001, 'SK2', 'too_many_cards'];
        yield 'no numbered card' => [0, 'SK2', 'no_cards'];
        yield 'code unfit for storage' => [10, 'SK/2', 'unfit_code'];
    }

    #[DataProvider('refusals')]
    public function test_refuses_what_cannot_be_added(int $cards, string $code, string $reason): void
    {
        $this->source->withSet(FakeOnDemandSetSource::set(self::SK2, $code, $cards));

        try {
            ($this->handler)(new AddOnDemandSet('yugioh', self::SK2));
            self::fail('the set was added');
        } catch (OnDemandSetRefused $e) {
            self::assertSame($reason, $e->reason);
        }
        self::assertSame([], $this->sets->ofGame(GameCode::fromString('yugioh')));
        self::assertSame([], $this->bus->dispatched);
    }

    public function test_an_unreadable_source_is_reported(): void
    {
        $this->source->unavailable = true;

        $this->expectException(CatalogSourceUnavailable::class);

        ($this->handler)(new AddOnDemandSet('yugioh', self::SK2));
    }

    private function listed(string $code, string $name): Set
    {
        return Set::list(SetId::generate(), GameCode::fromString('yugioh'), $code, $name, null, 10, $name, new \DateTimeImmutable('2026-01-01'));
    }
}
