<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Application;

use App\Catalog\Application\Query\GetSetCardCounts;
use App\Catalog\Application\Query\GetSetCardCountsHandler;
use App\Catalog\Domain\Card;
use App\Catalog\Domain\CardId;
use App\Catalog\Domain\LocalizedNames;
use App\Catalog\Domain\SetId;
use App\Tests\Catalog\InMemory\InMemoryCardRepository;
use PHPUnit\Framework\TestCase;

final class GetSetCardCountsHandlerTest extends TestCase
{
    public function test_get_set_card_counts_returns_zero_for_empty_sets(): void
    {
        $cards = new InMemoryCardRepository();
        $full = SetId::generate();
        $empty = SetId::generate();
        foreach (['001', '002'] as $number) {
            $cards->save(Card::create(CardId::generate(), $full, $number, LocalizedNames::fromArray(['en' => 'Card']), [], $number));
        }
        $handler = new GetSetCardCountsHandler($cards);

        $counts = $handler(new GetSetCardCounts([$empty->toString(), $full->toString(), 'nope', $full->toString()]));

        self::assertSame([$empty->toString() => 0, $full->toString() => 2], $counts);
        self::assertSame([], $handler(new GetSetCardCounts([])));
    }
}
