<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Application;

use App\Catalog\Application\Query\LookUpOnDemandSets;
use App\Catalog\Application\Query\LookUpOnDemandSetsHandler;
use App\Catalog\Application\Query\OnDemandSetView;
use App\Catalog\Domain\Exception\GameNotFound;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;
use App\Catalog\Domain\SetOrigin;
use App\Tests\Catalog\FakeOnDemandSetSource;
use App\Tests\Catalog\InMemory\InMemorySetRepository;
use PHPUnit\Framework\TestCase;

final class LookUpOnDemandSetsHandlerTest extends TestCase
{
    private InMemorySetRepository $sets;
    private FakeOnDemandSetSource $source;
    private LookUpOnDemandSetsHandler $handler;

    protected function setUp(): void
    {
        $this->sets = new InMemorySetRepository();
        $this->source = new FakeOnDemandSetSource();
        $this->handler = new LookUpOnDemandSetsHandler($this->sets, $this->source);
    }

    public function test_lists_the_candidates_with_what_the_catalogue_already_holds(): void
    {
        $v1 = 'Set Card Lists:Token Pack Version 1.0 (TCG-EN)';
        $v2 = 'Set Card Lists:Token Pack Version 2.0 (TCG-EN)';
        $huge = 'Set Card Lists:Huge (TCG-EN)';
        $this->source
            ->withSet(FakeOnDemandSetSource::set($v1, 'TKN3', 7, 'EN', 'Token Pack Version 1.0'), 'TKN3')
            ->withSet(FakeOnDemandSetSource::set($v2, 'TKN3', 9, 'EN', 'Token Pack Version 2.0'), 'TKN3')
            ->withSet(FakeOnDemandSetSource::set($huge, 'TKN3', 1500, 'EN', 'Huge'), 'TKN3');
        $added = Set::addOnDemand(SetId::generate(), GameCode::fromString('yugioh'), SetOrigin::Yugipedia, 'TKN3', 'TKN3', 'EN', 'Token Pack Version 2.0', null, 9, $v2, new \DateTimeImmutable('2026-01-01'));
        $this->sets->save($added);

        /** @var list<OnDemandSetView> $views */
        $views = ($this->handler)(new LookUpOnDemandSets('yugioh', '  TKN3 '));

        self::assertSame(['TKN3'], $this->source->lookedUp, 'trimmed');
        self::assertSame([$v1, $v2, $huge], array_map(static fn (OnDemandSetView $v): string => $v->reference, $views));
        self::assertSame(['Token Pack Version 1.0', 'TKN3', 'EN', 7, true, null, null], [$views[0]->name, $views[0]->code, $views[0]->region, $views[0]->cardCount, $views[0]->addable, $views[0]->refusal, $views[0]->existingSetId]);
        self::assertSame([false, 'exists', $added->id()->toString(), 'TKN3'], [$views[1]->addable, $views[1]->refusal, $views[1]->existingSetId, $views[1]->existingSetCode]);
        self::assertSame([false, 'too_many_cards'], [$views[2]->addable, $views[2]->refusal]);
    }

    public function test_a_set_of_the_game_source_with_the_same_code_and_name_is_linked(): void
    {
        $listed = Set::list(SetId::generate(), GameCode::fromString('yugioh'), 'LOB', 'Legend of Blue Eyes White Dragon', null, 126, 'Legend of Blue Eyes White Dragon', new \DateTimeImmutable('2026-01-01'));
        $this->sets->save($listed);
        $this->source->withSet(FakeOnDemandSetSource::set('Set Card Lists:Legend of Blue Eyes White Dragon (TCG-EN)', 'LOB', 126, 'EN', 'Legend of Blue-Eyes White Dragon'), 'LOB');

        $views = ($this->handler)(new LookUpOnDemandSets('yugioh', 'LOB'));

        self::assertCount(1, $views);
        self::assertSame($listed->id()->toString(), $views[0]->existingSetId, 'names compared without punctuation or case');
    }

    public function test_a_blank_or_overlong_query_finds_nothing_without_asking_the_source(): void
    {
        self::assertSame([], ($this->handler)(new LookUpOnDemandSets('yugioh', '  ')));
        self::assertSame([], ($this->handler)(new LookUpOnDemandSets('yugioh', str_repeat('a', 151))));
        self::assertSame([], $this->source->lookedUp);
    }

    public function test_a_game_without_on_demand_source_is_not_found(): void
    {
        $this->expectException(GameNotFound::class);

        ($this->handler)(new LookUpOnDemandSets('magic', 'SK2'));
    }
}
