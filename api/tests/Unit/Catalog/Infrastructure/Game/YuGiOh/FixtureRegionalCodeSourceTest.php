<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Infrastructure\Game\YuGiOh;

use App\Catalog\Infrastructure\Game\YuGiOh\FixtureRegionalCodeSource;
use PHPUnit\Framework\TestCase;

final class FixtureRegionalCodeSourceTest extends TestCase
{
    public function test_gives_the_codes_and_numbering_of_the_demo_sets_asked(): void
    {
        $source = new FixtureRegionalCodeSource(__DIR__.'/../../../../../../fixtures/catalog/yugioh');

        $found = $source->find(['DEMO1' => 'Demo Set: Mistwardens', 'DEMO2' => 'Demo Set: Clockwork Tides']);

        self::assertSame(['DEMO1'], array_keys($found));
        self::assertSame('DMF', $found['DEMO1']->codes->codeFor('fr'));
        self::assertSame('002', $found['DEMO1']->numbering->numberFor('DMF-F', '001'));
    }
}
