<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pricing\Infrastructure\Cardmarket;

use App\Pricing\Infrastructure\Cardmarket\CardmarketFileReader;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;

final class CardmarketFileReaderTest extends TestCase
{
    private string $file;

    /** @var list<array{string, array<mixed>}> */
    private array $logged = [];

    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir().'/cardmarket-reader-'.bin2hex(random_bytes(6)).'.json';
        file_put_contents($this->file, json_encode([
            'createdAt' => '2026-12-20T02:43:49+0100',
            'priceGuides' => [['avg' => 1.0], ['avg' => 1.0], ['idProduct' => 5, 'avg' => 1.0], ['idProduct' => 6, 'avg' => 1.0]],
            'products' => [['name' => 'No id', 'idExpansion' => 1], ['idProduct' => 5, 'name' => 'Kept', 'idExpansion' => 1], ['idProduct' => 6, 'name' => 'Other', 'idExpansion' => 1]],
        ], \JSON_THROW_ON_ERROR));
    }

    protected function tearDown(): void
    {
        unlink($this->file);
    }

    private function reader(): CardmarketFileReader
    {
        return new CardmarketFileReader(new class($this->logged) extends AbstractLogger {
            /** @param list<array{string, array<mixed>}> $logged */
            public function __construct(private array &$logged)
            {
            }

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->logged[] = [(string) $message, $context];
            }
        });
    }

    public function test_the_skipped_entries_are_logged_when_the_file_is_read_to_the_end(): void
    {
        foreach ($this->reader()->priceGuide($this->file)->entries as $entry) {
        }

        self::assertCount(1, $this->logged);
        self::assertSame(2, $this->logged[0][1]['count']);
    }

    public function test_the_skipped_entries_are_logged_when_the_reading_stops_early(): void
    {
        foreach ($this->reader()->priceGuide($this->file)->entries as $entry) {
            break; // the two invalid entries come before the first valid one
        }
        // The generator is destroyed with its iteration (finally).
        gc_collect_cycles();

        self::assertCount(1, $this->logged);
        self::assertSame(2, $this->logged[0][1]['count']);
    }

    public function test_the_skipped_products_are_logged_when_the_reading_stops_early(): void
    {
        foreach ($this->reader()->productList($this->file, 'yugioh')->products as $product) {
            break;
        }
        gc_collect_cycles();

        self::assertCount(1, $this->logged);
        self::assertSame(1, $this->logged[0][1]['count']);
    }

    public function test_holo_fields_fill_the_foil_price_when_foil_fields_are_absent(): void
    {
        file_put_contents($this->file, '{"createdAt": "2026-12-20T02:43:49+0100", "priceGuides": ['
            .'{"idProduct":825875,"avg":0.03,"low":0.02,"trend":0.04,"avg1":0.02,"avg7":0.03,"avg30":0.03,"avg-holo":0.2,"low-holo":0.02,"trend-holo":0.17,"avg1-holo":0.15,"avg7-holo":0.18,"avg30-holo":0.21},'
            .'{"idProduct":7,"trend-foil":1.5,"trend-holo":9.99,"avg30-holo":2.0}'
            .']}');

        $entries = iterator_to_array($this->reader()->priceGuide($this->file)->entries, false);

        self::assertSame(825875, $entries[0]->productId);
        self::assertSame(17, $entries[0]->foil->trend);
        self::assertSame(21, $entries[0]->foil->avg30);
        self::assertSame(4, $entries[0]->normal->trend);
        self::assertSame(150, $entries[1]->foil->trend, 'a "-foil" field wins over its "-holo" twin');
        self::assertSame(200, $entries[1]->foil->avg30, 'each field falls back on its own');
        self::assertNull($entries[1]->foil->avg);
    }

    public function test_nothing_is_logged_when_no_entry_is_skipped(): void
    {
        file_put_contents($this->file, '{"createdAt": "2026-12-20T02:43:49+0100", "priceGuides": [{"idProduct": 5}]}');

        foreach ($this->reader()->priceGuide($this->file)->entries as $entry) {
        }

        self::assertSame([], $this->logged);
    }

    public function test_a_real_cyberpunk_guide_entry_has_its_price_on_the_foil_side_only(): void
    {
        // Real excerpt of game 23: a Rare and above is only sold as a foil, its normal side reads trend 0 (no data).
        $path = __DIR__.'/../../../../Fixtures/cardmarket/cyberpunk/price_guide.json';
        $entries = [];
        foreach ((new CardmarketFileReader())->priceGuide($path)->entries as $entry) {
            $entries[$entry->productId] = $entry;
        }

        self::assertCount(26, $entries);
        self::assertSame(96, $entries[905088]->foil->reference());
        self::assertNull($entries[905088]->normal->trend);
        self::assertNull($entries[905088]->normal->reference());
        self::assertSame(6, $entries[905113]->normal->reference(), 'a Common is priced on its normal side');
    }
}
