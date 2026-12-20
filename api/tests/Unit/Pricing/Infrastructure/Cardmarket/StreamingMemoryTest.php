<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pricing\Infrastructure\Cardmarket;

use App\Pricing\Infrastructure\Cardmarket\CardmarketFileReader;
use App\Pricing\Infrastructure\Cardmarket\CardmarketPriceSource;
use App\Tests\Shared\FrozenClock;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;

/**
 * The real price guide is 15 MB and more, read by a worker limited to 128 MB: the download, its check and the
 * reading of the entries must all stream.
 */
final class StreamingMemoryTest extends TestCase
{
    private const ENTRIES = 200_000;
    private const MAX_GROWTH = 32 * 1024 * 1024;

    private string $directory;

    private string $generated;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/cardmarket-memory-'.bin2hex(random_bytes(6));
        $this->generated = sys_get_temp_dir().'/cardmarket-generated-'.bin2hex(random_bytes(6)).'.json';

        $handle = fopen($this->generated, 'w');
        self::assertNotFalse($handle);
        fwrite($handle, '{"version":1,"createdAt":"2026-12-20T02:43:49+0100","priceGuides":[');
        for ($id = 1; $id <= self::ENTRIES; ++$id) {
            $euros = ($id % 5000 + 1) / 100;
            fwrite($handle, (1 === $id ? '' : ',').\sprintf(
                '{"idProduct":%d,"idCategory":5,"avg":%2$.2f,"low":%2$.2f,"trend":%2$.2f,"avg1":%2$.2f,"avg7":%2$.2f,"avg30":%2$.2f,"avg-foil":null,"low-foil":null,"trend-foil":null,"avg1-foil":null,"avg7-foil":null,"avg30-foil":null}',
                $id,
                $euros,
            ));
        }
        fwrite($handle, ']}');
        fclose($handle);
    }

    protected function tearDown(): void
    {
        foreach ([...glob($this->directory.'/*') ?: [], $this->generated] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        if (is_dir($this->directory)) {
            rmdir($this->directory);
        }
    }

    public function test_checking_and_reading_200000_cached_entries_keeps_memory_bounded(): void
    {
        // The file is the fresh cache of the source: no request (MockResponse buffers whole bodies, unlike the real
        // transport whose chunks are written one by one to the temporary file).
        mkdir($this->directory);
        $cached = $this->directory.'/price_guide_3.json';
        rename($this->generated, $cached);
        $clock = new FrozenClock('2026-12-20 06:00:00');
        touch($cached, $clock->now()->getTimestamp());
        $client = new MockHttpClient(static fn (): never => throw new \LogicException('No request expected.'));
        $reader = new CardmarketFileReader();
        $source = new CardmarketPriceSource($client, $clock, $this->directory, $reader);

        gc_collect_cycles();
        $before = memory_get_usage();
        memory_reset_peak_usage();

        // The check run on every download, then the full reading.
        $reader->check($cached, CardmarketFileReader::PRICE_GUIDES);
        $guide = $source->priceGuide('yugioh', 3);
        $count = 0;
        $last = null;
        foreach ($guide->entries as $entry) {
            ++$count;
            $last = $entry;
        }

        $growth = memory_get_peak_usage() - $before;
        self::assertSame(self::ENTRIES, $count);
        self::assertSame(self::ENTRIES, $last->productId);
        self::assertSame(1, $last->normal->avg);
        self::assertLessThan(self::MAX_GROWTH, $growth, \sprintf('peak memory grew by %.1f MB', $growth / 1048576));
    }
}
