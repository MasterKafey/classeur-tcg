<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Infrastructure\Game\Cyberpunk;

use App\Catalog\Domain\Port\SourceSet;
use App\Catalog\Infrastructure\Game\Cyberpunk\CyberpunkRules;
use App\Catalog\Infrastructure\Game\Cyberpunk\FixtureCyberpunkSource;
use PHPUnit\Framework\TestCase;

/** The demo set shipped in fixtures/catalog/cyberpunk. */
final class FixtureCyberpunkSourceTest extends TestCase
{
    private const DIRECTORY = __DIR__.'/../../../../../../fixtures/catalog/cyberpunk';

    private function source(): FixtureCyberpunkSource
    {
        return new FixtureCyberpunkSource(self::DIRECTORY, new CyberpunkRules());
    }

    public function test_the_demo_set_then_its_derived_promo_set(): void
    {
        $sets = array_map(
            static fn (SourceSet $s): array => [$s->code, $s->name, $s->declaredCardCount, $s->releaseDate?->format('Y-m-d'), $s->sourceRef],
            $this->source()->listSets(),
        );

        self::assertSame([
            ['CPD', 'Démo Cyberpunk', 7, '2026-11-06', 'CPD'],
            ['CPP', 'Promos démo', 1, '2026-11-06', 'CPP'],
        ], $sets);
    }

    public function test_the_cards_of_a_set(): void
    {
        $cards = $this->source()->fetchSet('CPP', 'CPP');

        self::assertCount(1, $cards);
        self::assertSame(['001', ['en' => 'Glitch Daemon'], 'CPD-003_cpp-001'], [$cards[0]->number, $cards[0]->names, $cards[0]->sourceCardId]);
        self::assertSame([], $this->source()->fetchSet('NOPE', 'NOPE'));
    }

    public function test_every_card_shows_the_placeholder(): void
    {
        $url = $this->source()->imageUrl('CPD-001');

        self::assertStringStartsWith('file://', $url);
        self::assertStringEndsWith('/fixtures/catalog/cyberpunk/placeholder.webp', $url);
        self::assertFileExists(substr($url, \strlen('file://')));
    }

    public function test_set_references_are_stable(): void
    {
        self::assertTrue($this->source()->hasStableSetRefs(), 'it stands for Deckodex');
    }
}
