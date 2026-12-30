<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Infrastructure\Game\Cyberpunk;

use App\Catalog\Domain\Exception\InvalidSourceData;
use App\Catalog\Domain\Port\SourceCard;
use App\Catalog\Domain\Port\SourcePrinting;
use App\Catalog\Domain\Port\SourceSet;
use App\Catalog\Infrastructure\Game\Cyberpunk\CyberpunkRules;
use App\Catalog\Infrastructure\Game\Cyberpunk\DeckodexCatalog;
use App\Tests\Shared\SpyLogger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;

/** Reduced real responses of Deckodex (tests/Fixtures/deckodex), never the network. */
final class DeckodexCatalogTest extends TestCase
{
    private const FIXTURES = __DIR__.'/../../../../../Fixtures/deckodex/';

    /** @return array<mixed> */
    private static function payload(string $file): array
    {
        $data = json_decode((string) file_get_contents(self::FIXTURES.$file), true);
        self::assertIsArray($data);

        return $data;
    }

    private function catalog(string $file = 'cards.json', ?SpyLogger $logger = null): DeckodexCatalog
    {
        return DeckodexCatalog::fromCards(self::payload($file), new CyberpunkRules(), $logger ?? new SpyLogger());
    }

    private function card(DeckodexCatalog $catalog, string $set, string $number): SourceCard
    {
        foreach ($catalog->cardsOf($set) as $card) {
            if ($card->number === $number) {
                return $card;
            }
        }
        self::fail(\sprintf('No card %s in %s.', $number, $set));
    }

    /** @return list<array{string, string}> rarity and finish of each version */
    private static function versions(SourceCard $card): array
    {
        return array_map(static fn (SourcePrinting $p): array => [$p->rarity->toString(), $p->finish->value], $card->printings);
    }

    public function test_sets_include_promo_sets_derived_from_prints(): void
    {
        $sets = $this->catalog()->sets(self::payload('sets.json'));

        self::assertSame(['MS01', 'SD01', 'SD02', 'EOR01', 'NCB01', 'PRM01', 'PRR', 'TOP'], array_map(static fn (SourceSet $s): string => $s->code, $sets));
        self::assertSame([12, 2, 1, 2, 2, 2, 5, 1], array_map(static fn (SourceSet $s): int => $s->declaredCardCount, $sets));
        self::assertSame(['Welcome to Night City', 'The Heist', 'Embracing Power', 'Edgerunner Open Season 1', 'Night City Brawl Season 1', 'Set 1 Promos', 'Pre-Release', 'Box Toppers'], array_map(static fn (SourceSet $s): string => $s->name, $sets));
        foreach ($sets as $set) {
            self::assertSame('2026-11-06', $set->releaseDate?->format('Y-m-d'), $set->code);
            self::assertSame($set->code, $set->sourceRef);
        }
    }

    public function test_a_set_without_any_print_keeps_its_declared_count_and_a_promo_without_known_prefix_has_no_date(): void
    {
        $catalog = DeckodexCatalog::fromCards(['game' => 'cyberpunk', 'cards' => [[
            'cardNumber' => 'ZZZ-001', 'name' => 'Lone', 'type' => 'Unit', 'color' => 'red',
            'prints' => [['cardId' => 'ZZZ-001_p-001', 'rarity' => 'Common', 'setCode' => 'PRX', 'setName' => 'Promo X (Beta)', 'imageUrl' => null]],
        ]]], new CyberpunkRules());

        $sets = $catalog->sets(self::payload('sets.json'));

        self::assertSame([['MS01', 140], ['SD01', 5], ['SD02', 5], ['PRX', 1]], array_map(static fn (SourceSet $s): array => [$s->code, $s->declaredCardCount], $sets));
        self::assertSame('Promo X', $sets[3]->name);
        self::assertNull($sets[3]->releaseDate);
    }

    public function test_a_card_has_its_normal_and_beta_versions(): void
    {
        $card = $this->card($this->catalog(), 'MS01', '001');

        self::assertSame([['E', 'normal'], ['E', 'beta']], self::versions($card));
        self::assertSame('MS01-001', $card->sourceCardId);
        self::assertSame(['en' => 'Adam Smasher: Ender of Legends'], $card->names);
        self::assertSame('legend', $card->attributes['family']);
        self::assertSame(['Epic', 'Epic'], array_map(static fn (SourcePrinting $p): ?string => $p->sourceLabel, $card->printings));
    }

    public function test_iconic_and_alternative_arts_are_cards_of_their_own(): void
    {
        $catalog = $this->catalog();

        $iconic = $this->card($catalog, 'MS01', '141');
        self::assertSame([['IL', 'normal'], ['IL', 'beta']], self::versions($iconic));
        self::assertSame('MS01-001_r-141', $iconic->sourceCardId);

        $alternative = $this->card($catalog, 'MS01', '005B');
        self::assertSame([['R', 'normal'], ['R', 'beta']], self::versions($alternative));
        self::assertSame('MS01-005A_r-005b', $alternative->sourceCardId);

        self::assertCount(12, $catalog->cardsOf('MS01'));
    }

    public function test_a_reprint_takes_its_number_in_the_starter_deck(): void
    {
        $card = $this->card($this->catalog(), 'SD01', '003');

        self::assertSame(['en' => 'Heywood Ripperdoc'], $card->names);
        self::assertSame([['U', 'normal'], ['U', 'beta']], self::versions($card));
    }

    public function test_pre_release_betas_with_their_own_numbering(): void
    {
        $catalog = $this->catalog();
        $numbers = array_map(static fn (SourceCard $c): string => $c->number, $catalog->cardsOf('PRR'));
        sort($numbers);

        self::assertSame(['001', '002', '003', '011', 'B002'], $numbers);
        self::assertSame([['E', 'normal'], ['E', 'beta']], self::versions($this->card($catalog, 'PRR', '001')));
        self::assertSame(['en' => 'Dexter DeShawn: Off the Grid'], $this->card($catalog, 'PRR', '002')->names);

        $royce = $this->card($catalog, 'PRR', 'B002');
        self::assertSame([['R', 'beta']], self::versions($royce));
        self::assertSame(['en' => 'Royce: Psycho on the Edge'], $royce->names);
        self::assertSame('MS01-004_preb-002', $royce->sourceCardId);

        self::assertSame([['NR', 'beta']], self::versions($this->card($catalog, 'PRR', '011')));
    }

    public function test_image_url_is_the_print_one(): void
    {
        $catalog = $this->catalog();

        self::assertSame('https://img.deckodex.com/MS01-001-a1.webp', $catalog->imageUrlOf('MS01-001_b-b001'));
        self::assertNull($catalog->imageUrlOf('NOPE'));
    }

    /** cards-edge.json is a synthetic payload: every odd field Deckodex's schema allows, in one invented set. */
    public function test_edge_payload_falls_back_or_skips_without_failing(): void
    {
        $logger = new SpyLogger();
        $catalog = $this->catalog('cards-edge.json', $logger);

        self::assertSame(['001', '002', '003'], array_map(static fn (SourceCard $c): string => $c->number, $catalog->cardsOf('EDG')));
        self::assertSame(['en' => 'Null Rarity Runner'], $this->card($catalog, 'EDG', '001')->names);

        $nullRarity = $this->card($catalog, 'EDG', '001')->printings;
        self::assertSame([['C', 'normal', null]], array_map(static fn (SourcePrinting $p): array => [$p->rarity->toString(), $p->finish->value, $p->sourceLabel], $nullRarity));

        $unknown = $this->card($catalog, 'EDG', '003');
        self::assertSame([['X-mythic-chrome', 'normal', 'Mythic Chrome']], array_map(static fn (SourcePrinting $p): array => [$p->rarity->toString(), $p->finish->value, $p->sourceLabel], $unknown->printings));
        self::assertSame(['family' => 'other', 'tags' => [], 'keywords' => []], $unknown->attributes);

        $twin = $this->card($catalog, 'EDG', '002');
        self::assertSame([['R', 'normal']], self::versions($twin));
        self::assertSame('EDG-002', $twin->sourceCardId);

        self::assertNull($catalog->imageUrlOf('EDG-001'));
        self::assertSame('https://example.org/x.webp', $catalog->imageUrlOf('EDG-003'));

        $warnings = array_values(array_filter($logger->records, static fn (array $r): bool => 'warning' === $r['level']));
        self::assertCount(3, $warnings, implode("\n", array_column($warnings, 'message')));
    }

    /**
     * @return iterable<string, array{array<mixed>}>
     */
    public static function invalidPayloads(): iterable
    {
        yield 'another game' => [['game' => 'gundam', 'cards' => []]];
        yield 'no card list' => [['game' => 'cyberpunk']];
        yield 'cards not a list' => [['game' => 'cyberpunk', 'cards' => ['a' => []]]];
    }

    /** @param array<mixed> $payload */
    #[DataProvider('invalidPayloads')]
    public function test_invalid_payload(array $payload): void
    {
        $this->expectException(InvalidSourceData::class);

        DeckodexCatalog::fromCards($payload, new CyberpunkRules());
    }

    public function test_a_catalog_built_with_a_logger_survives_a_cache_round_trip(): void
    {
        // DeckodexSource keeps the catalog in a real cache pool: it must hold plain data only, never a service.
        // Like the application's logger, this one cannot be serialised (it holds a closure).
        $logger = new class(static fn (): null => null) extends AbstractLogger {
            public function __construct(private readonly \Closure $sink)
            {
            }

            public function log($level, \Stringable|string $message, array $context = []): void
            {
                ($this->sink)();
            }
        };
        $catalog = DeckodexCatalog::fromCards(self::payload('cards.json'), new CyberpunkRules(), $logger);

        $restored = unserialize(serialize($catalog));

        self::assertInstanceOf(DeckodexCatalog::class, $restored);
        self::assertEquals($catalog->cardsOf('MS01'), $restored->cardsOf('MS01'));
        self::assertEquals($catalog->sets(self::payload('sets.json')), $restored->sets(self::payload('sets.json')));
    }

    public function test_an_odd_set_entry_is_skipped_with_a_warning_and_the_list_goes_on(): void
    {
        $logger = new SpyLogger();
        $catalog = DeckodexCatalog::fromCards(['game' => 'cyberpunk', 'cards' => []], new CyberpunkRules());

        $sets = $catalog->sets(['game' => 'cyberpunk', 'sets' => [
            ['code' => 'AAA', 'name' => 'First', 'releaseDate' => '2026-11-06', 'cardCount' => 3],
            ['code' => 'BBB', 'name' => null, 'releaseDate' => '2026-11-06', 'cardCount' => 3],
            ['name' => 'No code', 'releaseDate' => '2026-11-06', 'cardCount' => 3],
            ['code' => 'AAA', 'name' => 'Duplicate', 'releaseDate' => '2026-11-06', 'cardCount' => 9],
            'not a set',
            ['code' => 'CCC', 'name' => 'Last', 'releaseDate' => null, 'cardCount' => 1],
        ]], $logger);

        self::assertSame([['AAA', 'First', 3], ['CCC', 'Last', 1]], array_map(static fn (SourceSet $s): array => [$s->code, $s->name, $s->declaredCardCount], $sets));
        self::assertCount(4, $logger->records);
        foreach ($logger->records as $record) {
            self::assertSame('warning', $record['level']);
        }
    }

    /**
     * @return iterable<string, array{array<mixed>}>
     */
    public static function invalidSetPayloads(): iterable
    {
        yield 'another game' => [['game' => 'gundam', 'sets' => []]];
        yield 'no set list' => [['game' => 'cyberpunk']];
        yield 'a set list that is not a list' => [['game' => 'cyberpunk', 'sets' => ['a' => ['code' => 'X', 'name' => 'X']]]];
    }

    /** @param array<mixed> $payload */
    #[DataProvider('invalidSetPayloads')]
    public function test_invalid_set_payload(array $payload): void
    {
        $this->expectException(InvalidSourceData::class);

        $this->catalog()->sets($payload);
    }
}
