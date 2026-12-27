<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Infrastructure\Game\Pokemon;

use App\Catalog\Application\Exception\ImageUnavailable;
use App\Catalog\Domain\Exception\CatalogSourceUnavailable;
use App\Catalog\Domain\Port\SourceCard;
use App\Catalog\Domain\Port\SourceSet;
use App\Catalog\Infrastructure\Game\Pokemon\PokemonRules;
use App\Catalog\Infrastructure\Game\Pokemon\TcgdexSource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/** Reduced real responses of TCGdex (tests/Fixtures/tcgdex), never the network. */
final class TcgdexSourceTest extends TestCase
{
    private const FIXTURES = __DIR__.'/../../../../../Fixtures/tcgdex/';

    /** @var list<string> the paths asked to the mocked API */
    private array $requests = [];

    /** @var list<array{string, string}> the log records (level, message) */
    private array $logs = [];

    /** @param array<string, string> $overrides path (e.g. "fr/cards/sv10-001") => body, replacing the fixture file */
    private function source(array $overrides = [], int $forcedStatus = 0): TcgdexSource
    {
        $logger = $this->logger();

        $client = new MockHttpClient(function (string $method, string $url) use ($overrides, $forcedStatus): MockResponse {
            $path = (string) preg_replace('#\A/v2/#', '', (string) parse_url($url, \PHP_URL_PATH));
            $this->requests[] = $path;

            if ($forcedStatus > 0) {
                return new MockResponse('{"title":"error"}', ['http_code' => $forcedStatus]);
            }
            if (isset($overrides[$path])) {
                return new MockResponse($overrides[$path]);
            }
            $file = self::FIXTURES.$this->fileFor($path);
            if (!is_file($file)) {
                return new MockResponse('{"type":"https://tcgdex.dev/errors/not-found","status":404}', ['http_code' => 404]);
            }

            return new MockResponse((string) file_get_contents($file));
        }, 'https://api.tcgdex.net/v2/');

        return new TcgdexSource($client, new PokemonRules(), $logger);
    }

    /** A logger that records into $this->logs, the context interpolated into the message. */
    private function logger(): AbstractLogger
    {
        $logs = &$this->logs;

        return new class($logs) extends AbstractLogger {
            /** @param list<array{string, string}> $logs */
            public function __construct(private array &$logs)
            {
            }

            public function log(mixed $level, string|\Stringable $message, array $context = []): void
            {
                $text = (string) $message;
                foreach ($context as $key => $value) {
                    $text = str_replace('{'.$key.'}', \is_scalar($value) ? (string) $value : '', $text);
                }
                $this->logs[] = [\is_string($level) ? $level : 'unknown', $text];
            }
        };
    }

    /** @param \Closure(string): MockResponse $byPath path (e.g. "fr/sets") => response */
    private function sourceAnswering(\Closure $byPath): TcgdexSource
    {
        $client = new MockHttpClient(function (string $method, string $url) use ($byPath): MockResponse {
            $path = (string) preg_replace('#\A/v2/#', '', (string) parse_url($url, \PHP_URL_PATH));
            $this->requests[] = $path;

            return $byPath($path);
        }, 'https://api.tcgdex.net/v2/');

        return new TcgdexSource($client, new PokemonRules(), $this->logger());
    }

    private function fileFor(string $path): string
    {
        if ('fr/sets' === $path) {
            return 'sets-fr.json';
        }
        if ('fr/series/tcgp' === $path) {
            return 'series-tcgp.json';
        }
        if (1 === preg_match('#\A(fr|en)/(sets|cards)/([A-Za-z0-9.-]+)\z#', $path, $m)) {
            return ('sets' === $m[2] ? 'set-' : 'card-').$m[3].'-'.$m[1].'.json';
        }

        return 'none';
    }

    /** @return array<int|string, SourceCard> by number */
    private function cardsOf(string $ref = 'sv10', ?TcgdexSource $source = null): array
    {
        $cards = [];
        foreach (($source ?? $this->source())->fetchSet($ref, 'X') as $card) {
            $cards[$card->number] = $card;
        }

        return $cards;
    }

    /** @return array<string, ?int> finish value => Cardmarket id */
    private static function versions(SourceCard $card): array
    {
        $result = [];
        foreach ($card->printings as $printing) {
            $result[$printing->finish->value] = $printing->cardmarketId;
        }

        return $result;
    }

    /** @return array<string, SourceSet> by source reference */
    private function setsByRef(): array
    {
        $sets = [];
        foreach ($this->source()->listSets() as $set) {
            $sets[$set->sourceRef] = $set;
        }

        return $sets;
    }

    public function test_lists_sets_without_tcgp(): void
    {
        self::assertSame(['dp7', 'swsh1', 'swsh3', 'sv08.5', 'sv10'], array_keys($this->setsByRef()));
        self::assertNotContains('fr/sets/A1', $this->requests);
    }

    public function test_set_code_falls_back_to_official_then_id(): void
    {
        $sets = $this->setsByRef();

        self::assertSame('RVD', $sets['sv10']->code);
        self::assertSame('PRE', $sets['sv08.5']->code);
        // dp7 and swsh3 share the localized "TEM": the second one, in the order of the source, takes its id.
        self::assertSame('TEM', $sets['dp7']->code);
        self::assertSame('SWSH3', $sets['swsh3']->code);
    }

    public function test_set_code_is_the_uppercase_id_without_any_abbreviation(): void
    {
        $list = (string) json_encode([['id' => 'xy9', 'name' => 'Xy']]);
        $detail = (string) json_encode(['id' => 'xy9', 'name' => 'Xy', 'cardCount' => ['total' => 3]]);

        $sets = $this->source(['fr/sets' => $list, 'fr/sets/xy9' => $detail])->listSets();

        self::assertSame('XY9', $sets[0]->code);
    }

    /**
     * @param list<array{string, array<string, string>}> $sets id => abbreviation, in the order of the source
     *
     * @return list<string> the codes
     */
    private function codesOf(array $sets): array
    {
        $overrides = ['fr/sets' => (string) json_encode(array_map(static fn (array $s): array => ['id' => $s[0], 'name' => 'N'], $sets))];
        foreach ($sets as [$id, $abbreviation]) {
            $overrides['fr/sets/'.$id] = (string) json_encode(['id' => $id, 'name' => 'N', 'abbreviation' => $abbreviation, 'cardCount' => ['total' => 1]]);
        }

        return array_map(static fn (SourceSet $s): string => $s->code, $this->source($overrides)->listSets());
    }

    public function test_set_codes_are_always_storable(): void
    {
        $codes = $this->codesOf([
            ['sv10.5b', []],
            ['swsh1', ['official' => 'SSH', 'localized' => 'E&B']],
            ['x1', ['official' => 'ÉV.1']],
            ['x2', ['localized' => '--', 'official' => 'AB']],
            ['x3', ['localized' => 'ABCDEFGHIJKLMNOP']],
        ]);

        self::assertSame(['SV10-5B', 'E-B', 'V-1', 'AB', 'ABCDEFGHIJKL'], $codes);
        foreach ($codes as $code) {
            self::assertMatchesRegularExpression('/\A[A-Z0-9-]{1,12}\z/', $code);
        }
    }

    public function test_set_code_collision_takes_the_normalised_id_then_a_counter(): void
    {
        $codes = $this->codesOf([
            ['a', ['localized' => 'TEM']],
            ['sv10.5b', ['localized' => 'TEM']],
            ['sv10-5b', ['localized' => 'TEM']],
            ['SV10.5B', ['localized' => 'TEM']],
        ]);

        self::assertSame(['TEM', 'SV10-5B', 'SV10-5B-2', 'SV10-5B-3'], $codes);
    }

    public function test_set_name_is_french_and_ref_is_tcgdex_id(): void
    {
        $set = $this->setsByRef()['sv10'];

        self::assertSame('Rivalités Destinées', $set->name);
        self::assertSame('sv10', $set->sourceRef);
        self::assertSame(244, $set->declaredCardCount);
        self::assertSame('2025-05-30', $set->releaseDate?->format('Y-m-d'));
    }

    public function test_fetch_set_gives_french_and_english_names(): void
    {
        $cards = $this->cardsOf();

        self::assertSame(['001', '002', '003', '231'], array_map('strval', array_keys($cards)));
        self::assertSame('Scarabrute de Luth', $cards['001']->names['fr']);
        self::assertSame("Ethan's Pinsir", $cards['001']->names['en']);
        self::assertNull($cards['001']->cardmarketId);
        self::assertSame(['category', 'hp', 'types', 'stage', 'illustrator', 'regulationMark'], array_keys($cards['001']->attributes));
    }

    public function test_requests_are_the_set_in_both_languages_then_one_card_each(): void
    {
        $this->cardsOf();

        self::assertSame(
            ['fr/sets/sv10', 'en/sets/sv10', 'fr/cards/sv10-001', 'fr/cards/sv10-002', 'fr/cards/sv10-003', 'en/cards/sv10-003', 'fr/cards/sv10-231'],
            $this->requests,
        );
    }

    public function test_card_versions_carry_their_cardmarket_id(): void
    {
        $card = $this->cardsOf()['001'];
        self::assertSame(['normal' => 825875, 'reverse' => 825875], self::versions($card));
        self::assertSame('U', $card->printings[0]->rarity->toString());
        self::assertSame('Peu Commune', $card->printings[0]->sourceLabel);

        // The Holo of this card, which has no Normal, is its base version; the order is the one of the source.
        self::assertEquals(
            ['normal' => 805422, 'reverse' => 805422, 'pokeball' => 806448, 'masterball' => 806449, 'cosmos' => 858733],
            self::versions($this->cardsOf('sv08.5')['033']),
        );
    }

    public function test_holo_only_card_has_one_normal_version(): void
    {
        self::assertSame(['normal' => 826105], self::versions($this->cardsOf()['231']));
    }

    public function test_card_without_detailed_variants_uses_flags(): void
    {
        self::assertSame(['normal' => null, 'reverse' => null], self::versions($this->cardsOf('swsh1')['2']));
    }

    public function test_card_without_rarity_gets_default(): void
    {
        $printing = $this->cardsOf()['002']->printings[0];

        self::assertSame('C', $printing->rarity->toString());
        self::assertNull($printing->sourceLabel);
    }

    public function test_unknown_variant_is_logged_as_a_warning_and_skipped(): void
    {
        $card = (string) json_encode([
            'id' => 'sv10-001', 'localId' => '001', 'name' => 'A', 'rarity' => 'Commune', 'image' => 'https://assets.tcgdex.net/fr/sv/sv10/001',
            'variants_detailed' => [['type' => 'Normal', 'thirdParty' => ['cardmarket' => 5]], ['type' => 'Holo', 'foil' => 'Mystery']],
        ]);

        $cards = $this->cardsOf('sv10', $this->source(['fr/cards/sv10-001' => $card]));

        self::assertSame(['normal' => 5], self::versions($cards['001']));
        $warnings = array_values(array_filter($this->logs, static fn (array $l): bool => 'warning' === $l[0]));
        self::assertCount(1, $warnings);
        self::assertStringContainsString('variant', $warnings[0][1]);
    }

    public function test_card_missing_in_french_uses_english(): void
    {
        // The fixtures hold no French detail for sv10-003: the English one is read, and its name serves both languages.
        $cards = $this->cardsOf();

        self::assertContains('fr/cards/sv10-003', $this->requests);
        self::assertContains('en/cards/sv10-003', $this->requests);
        self::assertSame('Yanmega ex', $cards['003']->names['en']);
        self::assertSame('Yanmega ex', $cards['003']->names['fr']);
        self::assertSame('RR', $cards['003']->printings[0]->rarity->toString());
    }

    public function test_image_url_is_french_high_jpg_with_english_fallback(): void
    {
        $source = $this->source();
        $cards = $this->cardsOf('sv10', $source);

        self::assertSame('https://assets.tcgdex.net/fr/sv/sv10/001/high.jpg', $source->imageUrl($cards['001']));
        self::assertSame('https://assets.tcgdex.net/fr/sv/sv10/001/high.jpg', $source->imageUrl($cards['001']->sourceCardId));
        self::assertSame('https://assets.tcgdex.net/en/sv/sv10/003/high.jpg', $source->imageUrl($cards['003']));
    }

    public function test_french_card_without_image_uses_the_english_one_of_the_set_listing(): void
    {
        $detail = (string) json_encode(['id' => 'sv10-001', 'localId' => '001', 'name' => 'Scarabrute de Luth', 'rarity' => 'Commune']);
        $source = $this->source(['fr/cards/sv10-001' => $detail]);

        $card = $this->cardsOf('sv10', $source)['001'];

        self::assertSame('en/sv/sv10/001', $card->sourceCardId);
        self::assertSame('https://assets.tcgdex.net/en/sv/sv10/001/high.jpg', $source->imageUrl($card));
    }

    public function test_image_url_refuses_an_unusable_id(): void
    {
        $this->expectException(ImageUnavailable::class);

        $this->source()->imageUrl('sv10-001');
    }

    public function test_unavailable_source_throws(): void
    {
        $this->expectException(CatalogSourceUnavailable::class);

        $this->source([], 503)->listSets();
    }

    public function test_unknown_set_is_empty(): void
    {
        self::assertSame([], $this->source()->fetchSet('nope', 'X'));
        self::assertSame([], $this->source()->fetchSet('../x', 'X'));
    }

    public function test_image_url_is_always_a_jpeg(): void
    {
        // The image fetcher accepts JPEG only and stored images are .jpg: TCGdex serves high.jpg as image/jpeg.
        $source = $this->source();
        $cards = $this->cardsOf('sv10', $source);

        self::assertNotSame([], $cards);
        foreach ($cards as $card) {
            self::assertStringEndsWith('/high.jpg', $source->imageUrl($card));
        }
    }

    /** @return iterable<string, array{string}> */
    public static function dotSegmentImageIds(): iterable
    {
        yield 'parent segment' => ['fr/sv/../001'];
        yield 'current segment' => ['fr/./sv10/001'];
        yield 'dotted last segment' => ['fr/sv/sv10/..'];
        yield 'three dots' => ['fr/.../sv10/001'];
    }

    #[DataProvider('dotSegmentImageIds')]
    public function test_image_url_refuses_dot_only_segments(string $id): void
    {
        $this->expectException(ImageUnavailable::class);

        $this->source()->imageUrl($id);
    }

    public function test_dot_only_set_refs_are_never_requested(): void
    {
        $list = (string) json_encode([['id' => '..', 'name' => 'A'], ['id' => '.', 'name' => 'B'], ['id' => 'xy9', 'name' => 'Xy']]);
        $detail = (string) json_encode(['id' => 'xy9', 'name' => 'Xy', 'cardCount' => ['total' => 3]]);

        $sets = $this->source(['fr/sets' => $list, 'fr/sets/xy9' => $detail])->listSets();
        $fetched = [...$this->source()->fetchSet('..', 'X'), ...$this->source()->fetchSet('.', 'X')];

        self::assertSame(['xy9'], array_map(static fn (SourceSet $s): string => $s->sourceRef, $sets));
        self::assertSame([], $fetched);
        // A ".." path would be resolved by the client ("fr/sets/.." -> "fr/"): only the expected paths are asked.
        self::assertSame(['fr/series/tcgp', 'fr/sets', 'fr/sets/xy9'], $this->requests);
    }

    public function test_dot_only_card_refs_are_never_requested(): void
    {
        $set = (string) json_encode(['id' => 'sv10', 'name' => 'R', 'cards' => [['id' => '..', 'localId' => '1', 'name' => 'A'], ['id' => '...', 'localId' => '2', 'name' => 'B']]]);

        self::assertSame([], $this->source(['fr/sets/sv10' => $set])->fetchSet('sv10', 'X'));
        self::assertSame(['fr/sets/sv10', 'en/sets/sv10'], $this->requests);
    }

    private static function setList(string ...$ids): string
    {
        return (string) json_encode(array_map(static fn (string $id): array => ['id' => $id, 'name' => 'N'], $ids));
    }

    private static function setDetail(string $path): MockResponse
    {
        $id = substr($path, \strlen('fr/sets/'));

        return new MockResponse((string) json_encode(['id' => $id, 'name' => 'N '.$id, 'cardCount' => ['total' => 3]]));
    }

    public function test_a_set_whose_detail_fails_is_skipped_with_a_warning(): void
    {
        $source = $this->sourceAnswering(static fn (string $path): MockResponse => match ($path) {
            'fr/series/tcgp' => new MockResponse('{"id":"tcgp","sets":[]}'),
            'fr/sets' => new MockResponse(self::setList('xy9', 'xy10', 'xy11')),
            'fr/sets/xy10' => new MockResponse('{"title":"error"}', ['http_code' => 502]),
            default => self::setDetail($path),
        });

        $sets = $source->listSets();

        self::assertSame(['xy9', 'xy11'], array_map(static fn (SourceSet $s): string => $s->sourceRef, $sets));
        $warnings = array_values(array_filter($this->logs, static fn (array $l): bool => 'warning' === $l[0]));
        self::assertCount(1, $warnings);
        self::assertStringContainsString('xy10', $warnings[0][1]);
    }

    public function test_a_set_whose_detail_has_a_transport_error_is_skipped(): void
    {
        $source = $this->sourceAnswering(static fn (string $path): MockResponse => match ($path) {
            'fr/series/tcgp' => new MockResponse('{"id":"tcgp","sets":[]}'),
            'fr/sets' => new MockResponse(self::setList('xy9', 'xy10')),
            'fr/sets/xy10' => new MockResponse('', ['error' => 'connection reset']),
            default => self::setDetail($path),
        });

        self::assertSame(['xy9'], array_map(static fn (SourceSet $s): string => $s->sourceRef, $source->listSets()));
    }

    public function test_a_failing_set_list_still_throws(): void
    {
        $source = $this->sourceAnswering(static fn (string $path): MockResponse => 'fr/sets' === $path
            ? new MockResponse('{"title":"error"}', ['http_code' => 503])
            : new MockResponse('{"id":"tcgp","sets":[]}'));

        $this->expectException(CatalogSourceUnavailable::class);

        $source->listSets();
    }

    public function test_a_failing_tcgp_series_still_throws(): void
    {
        $source = $this->sourceAnswering(static fn (string $path): MockResponse => 'fr/series/tcgp' === $path
            ? new MockResponse('', ['error' => 'timeout'])
            : new MockResponse(self::setList('xy9')));

        $this->expectException(CatalogSourceUnavailable::class);

        $source->listSets();
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function cardsWithoutAnyKnownVersion(): iterable
    {
        yield 'every detailed variant skipped' => [['variants_detailed' => [['type' => 'Reverse', 'foil' => 'Etoile'], ['type' => 'Shiny']]]];
        yield 'every flag false' => [['variants' => ['normal' => false, 'holo' => false, 'reverse' => false]]];
        yield 'no variants at all' => [[]];
    }

    /** @param array<string, mixed> $variants */
    #[DataProvider('cardsWithoutAnyKnownVersion')]
    public function test_a_card_without_any_known_version_keeps_one_normal_with_its_rarity(array $variants): void
    {
        $card = (string) json_encode(['id' => 'sv10-001', 'localId' => '001', 'name' => 'A', 'rarity' => 'Hyper rare', 'image' => 'https://assets.tcgdex.net/fr/sv/sv10/001'] + $variants);

        $printings = $this->cardsOf('sv10', $this->source(['fr/cards/sv10-001' => $card]))['001']->printings;

        self::assertCount(1, $printings);
        self::assertSame('normal', $printings[0]->finish->value);
        self::assertSame('HR', $printings[0]->rarity->toString());
        self::assertNull($printings[0]->cardmarketId);
    }

    public function test_a_gold_holo_alone_is_the_normal_version(): void
    {
        // RVD 239-244 as TCGdex gives them: a single Holo with the "Or" pattern.
        $card = (string) json_encode([
            'id' => 'sv10-001', 'localId' => '001', 'name' => 'A', 'rarity' => 'Hyper rare', 'image' => 'https://assets.tcgdex.net/fr/sv/sv10/001',
            'variants_detailed' => [['type' => 'Holo', 'foil' => 'Or', 'thirdParty' => ['cardmarket' => 826118]]],
        ]);

        $printings = $this->cardsOf('sv10', $this->source(['fr/cards/sv10-001' => $card]))['001']->printings;

        self::assertCount(1, $printings);
        self::assertSame('normal', $printings[0]->finish->value);
        self::assertSame(826118, $printings[0]->cardmarketId);
        self::assertSame('HR', $printings[0]->rarity->toString());
    }

    public function test_set_references_are_stable(): void
    {
        self::assertTrue($this->source()->hasStableSetRefs(), 'the TCGdex set id never changes, unlike the abbreviation behind the code');
        self::assertSame([], $this->requests);
    }
}
