<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Infrastructure\Game\YuGiOh;

use App\Catalog\Domain\RarityCode;
use App\Catalog\Infrastructure\Game\YuGiOh\FixturePrintingImageSource;
use PHPUnit\Framework\TestCase;

final class FixturePrintingImageSourceTest extends TestCase
{
    private string $directory;

    private FixturePrintingImageSource $source;

    protected function setUp(): void
    {
        $this->directory = \dirname(__DIR__, 6).'/fixtures/catalog/yugioh';
        $this->source = new FixturePrintingImageSource($this->directory);
    }

    /** @return list<RarityCode> */
    private static function rarities(string ...$codes): array
    {
        return array_values(array_map(RarityCode::fromString(...), $codes));
    }

    public function test_the_secret_rare_of_demo1_006_has_the_placeholder(): void
    {
        $urls = $this->source->imageUrls('DEMO1', 'Veilborn Colossus', self::rarities('UR', 'SCR'));

        self::assertSame(['SCR' => 'file://'.$this->directory.'/placeholder.jpg'], $urls);
        self::assertFileExists(substr($urls['SCR'], \strlen('file://')));
    }

    public function test_nothing_else_has_an_image(): void
    {
        self::assertSame([], $this->source->imageUrls('DEMO1', 'Veilborn Colossus', self::rarities('UR')));
        self::assertSame([], $this->source->imageUrls('DEMO2', 'Veilborn Colossus', self::rarities('SCR')));
        self::assertSame([], $this->source->imageUrls('DEMO1', 'Unknown Card', self::rarities('SCR')));
    }

    public function test_another_card_of_demo1_has_no_image(): void
    {
        $data = json_decode((string) file_get_contents($this->directory.'/DEMO1.json'), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        foreach ($data as $card) {
            self::assertIsArray($card);
            self::assertIsArray($card['names']);
            self::assertIsString($card['names']['en']);
            if ('006' !== $card['number']) {
                self::assertSame([], $this->source->imageUrls('DEMO1', $card['names']['en'], self::rarities('SCR', 'UR', 'C')));
            }
        }
    }
}
