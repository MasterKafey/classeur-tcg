<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Application;

use App\Catalog\Application\Query\ListMyNameCorrections;
use App\Catalog\Application\Query\ListMyNameCorrectionsHandler;
use App\Catalog\Application\Query\ListNameCorrections;
use App\Catalog\Application\Query\ListNameCorrectionsHandler;
use App\Catalog\Application\Query\NameCorrectionView;
use App\Catalog\Domain\Card;
use App\Catalog\Domain\NameCorrection;
use App\Catalog\Domain\NameCorrectionId;
use App\Catalog\Domain\Set;
use App\Tests\Catalog\DetachedCardRepository;
use App\Tests\Catalog\InMemory\InMemoryNameCorrectionRepository;
use App\Tests\Catalog\InMemory\InMemorySetRepository;
use App\Tests\Catalog\NameCorrectionFixtures;
use App\Tests\Catalog\StubDisplayNamesQueryBus;
use PHPUnit\Framework\TestCase;

final class ListNameCorrectionsHandlersTest extends TestCase
{
    private InMemoryNameCorrectionRepository $corrections;
    private DetachedCardRepository $cards;
    private InMemorySetRepository $sets;
    private Set $set;
    private Card $card;
    private int $minute = 0;

    protected function setUp(): void
    {
        $this->corrections = new InMemoryNameCorrectionRepository();
        $this->cards = new DetachedCardRepository();
        $this->sets = new InMemorySetRepository();
        $this->set = NameCorrectionFixtures::set('LOB');
        $this->sets->save($this->set);
        $this->card = NameCorrectionFixtures::card($this->set, '005');
        $this->cards->seed($this->card);
    }

    private function propose(string $by, string $name = 'Magicien Sombre'): NameCorrection
    {
        $at = (new \DateTimeImmutable('2026-12-21 10:00:00+00:00'))->modify('+'.++$this->minute.' minutes');
        $correction = NameCorrection::propose(NameCorrectionId::generate(), $this->card->id(), $this->set->id(), 'fr', $name, $by, $at);
        $this->corrections->save($correction);

        return $correction;
    }

    private function admin(StubDisplayNamesQueryBus $bus): ListNameCorrectionsHandler
    {
        return new ListNameCorrectionsHandler($this->corrections, $this->cards, $this->sets, $bus);
    }

    public function test_it_filters_by_status_and_maps_the_view(): void
    {
        $pending = $this->propose('user-1');
        $accepted = $this->propose('user-2', 'Autre');
        $accepted->accept('admin-1', 'Autre', new \DateTimeImmutable('2026-12-21 12:00:00+00:00'));
        $bus = new StubDisplayNamesQueryBus(['user-1' => 'Jean', 'user-2' => 'Marie']);

        $result = ($this->admin($bus))(new ListNameCorrections('pending', 1));

        self::assertSame(1, $result['total']);
        self::assertSame(1, $result['page']);
        $view = $result['items'][0];
        self::assertSame($pending->id()->toString(), $view->id);
        self::assertSame($this->card->id()->toString(), $view->cardId);
        self::assertSame($this->set->id()->toString(), $view->setId);
        self::assertSame('LOB', $view->setCode);
        self::assertSame('005', $view->cardNumber);
        self::assertSame('fr', $view->language);
        self::assertSame('Magicien des Ténèbres', $view->currentName);
        self::assertSame('Dark Magician', $view->englishName);
        self::assertSame('Magicien Sombre', $view->proposedName);
        self::assertSame('pending', $view->status);
        self::assertSame('user-1', $view->proposedBy);
        self::assertSame('Jean', $view->proposedByName);
        self::assertSame('2026-12-21T10:01:00+00:00', $view->proposedAt);
        self::assertNull($view->decidedAt);
        self::assertNull($view->acceptedName);

        self::assertSame(2, ($this->admin($bus))(new ListNameCorrections(null, 1))['total'], 'null status: all');
        $done = ($this->admin($bus))(new ListNameCorrections('accepted', 1))['items'][0];
        self::assertSame('accepted', $done->status);
        self::assertSame('2026-12-21T12:00:00+00:00', $done->decidedAt);
        self::assertSame('Autre', $done->acceptedName);
    }

    public function test_it_paginates_by_twenty(): void
    {
        for ($i = 0; $i < 25; ++$i) {
            $this->propose('user-'.$i);
        }
        $bus = new StubDisplayNamesQueryBus();

        $first = ($this->admin($bus))(new ListNameCorrections('pending', 1));
        $second = ($this->admin($bus))(new ListNameCorrections('pending', 2));

        self::assertSame(25, $first['total']);
        self::assertCount(20, $first['items']);
        self::assertCount(5, $second['items']);
        self::assertSame(2, $second['page']);
    }

    public function test_a_deleted_author_gives_null_names(): void
    {
        $this->propose('user-gone');

        $view = ($this->admin(new StubDisplayNamesQueryBus()))(new ListNameCorrections(null, 1))['items'][0];

        self::assertSame('user-gone', $view->proposedBy);
        self::assertNull($view->proposedByName);
    }

    public function test_an_unknown_status_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ($this->admin(new StubDisplayNamesQueryBus()))(new ListNameCorrections('all', 1));
    }

    public function test_my_corrections_list_only_mine_newest_first(): void
    {
        $old = $this->propose('user-1', 'Ancien');
        $new = $this->propose('user-1', 'Récent');
        $this->propose('user-2');

        $views = (new ListMyNameCorrectionsHandler($this->corrections, $this->cards, $this->sets))(new ListMyNameCorrections('user-1'));

        self::assertSame([$new->id()->toString(), $old->id()->toString()], array_map(static fn (NameCorrectionView $v): string => $v->id, $views));
        self::assertSame('LOB', $views[0]->setCode);
    }
}
