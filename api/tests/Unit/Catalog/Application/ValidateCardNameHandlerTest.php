<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Application;

use App\Catalog\Application\Command\ValidateCardName;
use App\Catalog\Application\Command\ValidateCardNameHandler;
use App\Catalog\Domain\Card;
use App\Catalog\Domain\CardId;
use App\Catalog\Domain\Exception\CardNotFound;
use App\Catalog\Domain\LocalizedNames;
use App\Catalog\Domain\SetId;
use App\Tests\Catalog\DetachedCardRepository;
use App\Tests\Shared\ImmediateTransactionalSession;
use PHPUnit\Framework\TestCase;

final class ValidateCardNameHandlerTest extends TestCase
{
    private DetachedCardRepository $cards;
    private ImmediateTransactionalSession $transaction;
    private ValidateCardNameHandler $handler;

    protected function setUp(): void
    {
        $this->cards = new DetachedCardRepository();
        $this->transaction = new ImmediateTransactionalSession();
        $this->handler = new ValidateCardNameHandler($this->cards, $this->transaction);
    }

    public function test_a_new_name_is_validated_and_saved_then_the_same_name_changes_nothing(): void
    {
        $card = Card::create(CardId::generate(), SetId::generate(), '001', LocalizedNames::fromArray(['en' => 'Dark Magician', 'fr' => 'Magicien des Ténèbres']), [], '1');
        $this->cards->seed($card);

        self::assertTrue(($this->handler)(new ValidateCardName($card->id()->toString(), 'fr', 'Magicien Sombre')));

        $stored = $this->cards->find($card->id());
        self::assertNotNull($stored);
        self::assertSame(['fr' => 'Magicien Sombre'], $stored->validatedNames());
        self::assertSame('Magicien Sombre', $stored->names()->get('fr'));
        self::assertSame(1, $this->cards->saves);
        self::assertSame(['catalog.set_content.'.$card->setId()->toString()], $this->transaction->locks, 'serialised with the synchronisation of the set');

        self::assertFalse(($this->handler)(new ValidateCardName($card->id()->toString(), 'fr', 'Magicien Sombre')));
        self::assertSame(1, $this->cards->saves, 'nothing written when nothing changes');
    }

    public function test_an_identical_name_is_protected_once_then_nothing_is_written(): void
    {
        $card = Card::create(CardId::generate(), SetId::generate(), '001', LocalizedNames::fromArray(['en' => 'Dark Magician', 'fr' => 'Magicien Sombre']), [], '1');
        $this->cards->seed($card);

        self::assertFalse(($this->handler)(new ValidateCardName($card->id()->toString(), 'fr', 'Magicien Sombre')), 'already correct');

        $stored = $this->cards->find($card->id());
        self::assertNotNull($stored);
        self::assertSame(['fr' => 'Magicien Sombre'], $stored->validatedNames(), 'the protection is saved');
        self::assertSame(1, $this->cards->saves);

        self::assertFalse(($this->handler)(new ValidateCardName($card->id()->toString(), 'fr', 'Magicien Sombre')));
        self::assertSame(1, $this->cards->saves, 'a relaunch writes nothing');
    }

    public function test_an_unknown_or_malformed_card_is_refused(): void
    {
        try {
            ($this->handler)(new ValidateCardName(CardId::generate()->toString(), 'fr', 'Nom'));
            self::fail('expected CardNotFound');
        } catch (CardNotFound) {
        }

        $this->expectException(CardNotFound::class);
        ($this->handler)(new ValidateCardName('nope', 'fr', 'Nom'));
    }
}
