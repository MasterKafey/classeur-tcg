<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Application;

use App\Catalog\Application\Command\AddOnDemandSet;
use App\Catalog\Application\Command\AddOnDemandSetHandler;
use App\Catalog\Application\Exception\OnDemandSetExists;
use App\Catalog\Application\Exception\OnDemandSetNotFound;
use App\Catalog\Application\Exception\OnDemandSetRefused;
use App\Catalog\Application\Port\OnDemandAdditionQuota;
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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AddOnDemandSetHandlerTest extends TestCase
{
    private const SK2 = 'Set Card Lists:Structure Deck: Kaiba Volume 2 (OCG-JP)';
    private const USER = '0197c4e0-5f3a-7b2c-9d1e-8a4b6c2d1e0f';
    private const BCTK = 'Set Card Lists:Battle City Tournament Kit (TCG-EN)';

    private InMemorySetRepository $sets;
    private FakeOnDemandSetSource $source;
    private SpyCatalogLogger $logger;
    private AddOnDemandSetHandler $handler;

    protected function setUp(): void
    {
        $this->sets = new InMemorySetRepository();
        $this->source = new FakeOnDemandSetSource();
        $this->handler = new AddOnDemandSetHandler($this->sets, $this->source, new FrozenClock('2026-12-30 10:00:00+00:00'), $this->logger = new SpyCatalogLogger());
    }

    public function test_adds_a_japanese_set_under_its_code_and_region_and_leaves_its_content_to_the_first_follow(): void
    {
        $this->source->withSet(FakeOnDemandSetSource::set(self::SK2, 'SK2'));

        $id = ($this->handler)(new AddOnDemandSet('yugioh', self::SK2, self::USER));

        $set = $this->sets->get(SetId::fromString($id));
        // Stored apart from the code a set of the game's source may take some day.
        self::assertSame('SK2-JP', $set->code());
        self::assertSame(self::USER, $set->addedBy());
        self::assertSame('SK2', $set->printedCode());
        self::assertSame(SetOrigin::Yugipedia, $set->origin());
        self::assertSame('JP', $set->region());
        self::assertSame('Structure Deck: Kaiba Volume 2', $set->name());
        self::assertSame(57, $set->declaredCardCount());
        self::assertSame(self::SK2, $set->sourceRef());
        self::assertSame('2003-12-11', $set->releaseDate()?->format('Y-m-d'));
        self::assertSame(SetStatus::Listed, $set->status());
        self::assertSame(['game' => 'yugioh', 'code' => 'SK2-JP', 'reference' => self::SK2, 'userId' => self::USER], $this->logger->entries[0]['context'] ?? null);
    }

    public function test_only_a_set_about_to_be_added_by_a_user_takes_a_share_of_the_daily_quota(): void
    {
        $quota = new class implements OnDemandAdditionQuota {
            public int $claims = 0;

            public function claim(): void
            {
                ++$this->claims;
            }
        };
        $handler = new AddOnDemandSetHandler($this->sets, $this->source, new FrozenClock('2026-12-30 10:00:00+00:00'), new SpyCatalogLogger(), $quota);
        $this->source->withSet(FakeOnDemandSetSource::set(self::SK2, 'SK2'));
        $this->source->withSet(FakeOnDemandSetSource::set(self::BCTK, 'TKN4', 1500, 'EN', 'Too big'));

        foreach (['Set Card Lists:Nowhere (TCG-EN)', self::BCTK] as $failing) {
            try {
                $handler(new AddOnDemandSet('yugioh', $failing, self::USER));
                self::fail('added');
            } catch (OnDemandSetNotFound|OnDemandSetRefused) {
            }
        }
        self::assertSame(0, $quota->claims);

        $handler(new AddOnDemandSet('yugioh', self::SK2, self::USER));
        self::assertSame(1, $quota->claims);
        try {
            $handler(new AddOnDemandSet('yugioh', self::SK2, self::USER));
            self::fail('added twice');
        } catch (OnDemandSetExists) {
        }
        self::assertSame(1, $quota->claims, 'a set already there costs nothing');
    }

    public function test_an_addition_from_the_command_line_takes_no_share_of_the_quota(): void
    {
        $quota = new class implements OnDemandAdditionQuota {
            public function claim(): void
            {
                throw new \LogicException('claimed');
            }
        };
        $this->source->withSet(FakeOnDemandSetSource::set(self::SK2, 'SK2'));

        $id = (new AddOnDemandSetHandler($this->sets, $this->source, new FrozenClock('2026-12-30 10:00:00+00:00'), new SpyCatalogLogger(), $quota))(new AddOnDemandSet('yugioh', self::SK2));

        self::assertNotSame('', $id);
    }

    public function test_an_english_set_keeps_its_printed_code(): void
    {
        $this->source->withSet(FakeOnDemandSetSource::set(self::BCTK, 'TKN4', 7, 'EN', 'Battle City Tournament Kit'));

        $set = $this->sets->get(SetId::fromString(($this->handler)(new AddOnDemandSet('yugioh', self::BCTK))));

        self::assertSame(['TKN4', 'TKN4', null], [$set->code(), $set->printedCode(), $set->addedBy()]);
    }

    public function test_a_concurrent_addition_of_the_same_list_under_another_code_is_the_set_already_added(): void
    {
        $this->source->withSet(FakeOnDemandSetSource::set(self::SK2, 'SK2'));
        $concurrent = Set::addOnDemand(SetId::generate(), GameCode::fromString('yugioh'), SetOrigin::Yugipedia, 'SK2-JP-2', 'SK2', 'JP', 'Structure Deck: Kaiba Volume 2', null, 57, self::SK2, new \DateTimeImmutable('2026-01-01'));
        $this->sets->beforeAdd = function () use ($concurrent): void {
            $this->sets->beforeAdd = null;
            $this->sets->add($concurrent);
        };

        try {
            ($this->handler)(new AddOnDemandSet('yugioh', self::SK2));
            self::fail('a second set was added');
        } catch (OnDemandSetExists $e) {
            self::assertSame($concurrent->id()->toString(), $e->setId);
        }
        self::assertCount(1, $this->sets->ofGame(GameCode::fromString('yugioh')));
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
        $this->sets->save($this->listed('SK2-JP', 'Another SK2-JP'));
        $this->source->withSet(FakeOnDemandSetSource::set(self::SK2, 'SK2'));

        $set = $this->sets->get(SetId::fromString(($this->handler)(new AddOnDemandSet('yugioh', self::SK2))));

        self::assertSame(['SK2-JP-2', 'SK2'], [$set->code(), $set->printedCode()]);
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
