<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Application;

use App\Catalog\Application\Query\SetDetail;
use App\Catalog\Application\Query\SetSummary;
use PHPUnit\Framework\TestCase;

final class SetDetailTest extends TestCase
{
    public function test_the_payload_turns_image_keys_into_urls_under_the_prefix(): void
    {
        $rarity = ['code' => 'SR', 'label' => 'Super Rare', 'shortLabel' => 'Super', 'prestige' => false, 'quickHint' => 'super'];
        $detail = new SetDetail(new SetSummary('s1', 'yugioh', 'AAA', 'Alpha', '2026-01-16', 2, 'ready', ['fr' => 'AAF']), [
            ['id' => 'c1', 'number' => '001', 'names' => ['fr' => 'Un'], 'attributes' => [], 'imageKey' => 'yugioh/AAA/001.jpg', 'printings' => [
                ['id' => 'p1', 'rarity' => $rarity, 'finish' => 'normal', 'imageKey' => 'yugioh/AAA/001-SR.jpg'],
                ['id' => 'p2', 'rarity' => $rarity, 'finish' => 'holo', 'imageKey' => null],
            ]],
            ['id' => 'c2', 'number' => '002', 'names' => [], 'attributes' => ['atk' => 1], 'imageKey' => null, 'printings' => []],
        ]);

        self::assertSame([
            'id' => 's1',
            'game' => 'yugioh',
            'code' => 'AAA',
            'name' => 'Alpha',
            'releaseDate' => '2026-01-16',
            'declaredCardCount' => 2,
            'status' => 'ready',
            'regionalCodes' => ['fr' => 'AAF'],
            'region' => null,
            'cards' => [
                ['id' => 'c1', 'number' => '001', 'names' => ['fr' => 'Un'], 'attributes' => [], 'printings' => [
                    ['id' => 'p1', 'rarity' => $rarity, 'finish' => 'normal', 'imageUrl' => '/img/yugioh/AAA/001-SR.jpg'],
                    ['id' => 'p2', 'rarity' => $rarity, 'finish' => 'holo', 'imageUrl' => null],
                ], 'imageUrl' => '/img/yugioh/AAA/001.jpg'],
                ['id' => 'c2', 'number' => '002', 'names' => [], 'attributes' => ['atk' => 1], 'printings' => [], 'imageUrl' => null],
            ],
        ], $detail->toPayload('/img/'));
    }
}
