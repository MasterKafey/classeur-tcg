<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Infrastructure;

use App\Catalog\Domain\Card;
use App\Catalog\Domain\CardId;
use App\Catalog\Domain\Finish;
use App\Catalog\Domain\LocalizedNames;
use App\Catalog\Domain\RarityCode;
use App\Catalog\Domain\SetId;
use App\Catalog\Infrastructure\Persistence\RepositoryQuickEntryContents;
use App\Tests\Catalog\InMemory\InMemoryCardRepository;
use PHPUnit\Framework\TestCase;

final class RepositoryQuickEntryContentsTest extends TestCase
{
    public function test_content_lists_each_card_and_the_printing_of_each_version(): void
    {
        $set = SetId::generate();
        $cards = new InMemoryCardRepository();
        $card = Card::create(CardId::generate(), $set, '001', LocalizedNames::fromArray(['en' => 'Card', 'fr' => 'Carte']), [], 'source-1');
        $card->addPrinting(RarityCode::fromString('R'), Finish::Normal);
        $card->addPrinting(RarityCode::fromString('R'), Finish::Foil);
        $cards->save($card);
        $cards->save(Card::create(CardId::generate(), SetId::generate(), '002', LocalizedNames::fromArray(['en' => 'Elsewhere']), [], 'source-2'));

        $content = (new RepositoryQuickEntryContents($cards))->of($set);

        self::assertSame(['001' => ['cardId' => $card->id()->toString(), 'names' => ['en' => 'Card', 'fr' => 'Carte']]], $content->cards);
        $ids = [];
        foreach ($card->printings() as $printing) {
            $ids[$printing->finish()->value] = $printing->id()->toString();
        }
        self::assertSame(['001' => ['R' => $ids]], $content->printings);
    }
}
