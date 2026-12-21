<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Application;

use App\Catalog\Application\Command\ProposeNameCorrection;
use App\Catalog\Application\Command\ProposeNameCorrectionHandler;
use App\Catalog\Application\Exception\CorrectionPending;
use App\Catalog\Application\Exception\SameName;
use App\Catalog\Domain\CorrectionStatus;
use App\Catalog\Domain\Exception\CardNotFound;
use App\Catalog\Domain\Exception\InvalidCorrectionName;
use App\Catalog\Domain\NameCorrectionId;
use App\Tests\Catalog\DetachedCardRepository;
use App\Tests\Catalog\InMemory\InMemoryNameCorrectionRepository;
use App\Tests\Catalog\NameCorrectionFixtures;
use App\Tests\Shared\FrozenClock;
use PHPUnit\Framework\TestCase;

final class ProposeNameCorrectionHandlerTest extends TestCase
{
    private DetachedCardRepository $cards;
    private InMemoryNameCorrectionRepository $corrections;
    private ProposeNameCorrectionHandler $handler;
    private string $cardId;

    protected function setUp(): void
    {
        $this->cards = new DetachedCardRepository();
        $this->corrections = new InMemoryNameCorrectionRepository();
        $this->handler = new ProposeNameCorrectionHandler($this->cards, $this->corrections, new FrozenClock('2026-12-21 10:00:00'));
        $card = NameCorrectionFixtures::card(NameCorrectionFixtures::set());
        $this->cards->seed($card);
        $this->cardId = $card->id()->toString();
    }

    public function test_it_records_a_pending_proposal_and_leaves_the_card_untouched(): void
    {
        $id = ($this->handler)(new ProposeNameCorrection('user-1', $this->cardId, 'fr', '  Magicien Sombre '));

        $correction = $this->corrections->find(NameCorrectionId::fromString($id));
        self::assertNotNull($correction);
        self::assertSame(CorrectionStatus::Pending, $correction->status());
        self::assertSame('Magicien Sombre', $correction->proposedName());
        self::assertSame('user-1', $correction->proposedBy());
        self::assertSame($this->cardId, $correction->cardId()->toString());
        $card = $this->cards->find($correction->cardId());
        self::assertNotNull($card);
        self::assertSame('Magicien des Ténèbres', $card->names()->get('fr'));
        self::assertSame([], $card->validatedNames());
        self::assertSame(0, $this->cards->saves);
    }

    public function test_the_current_name_is_a_useless_proposal(): void
    {
        $this->expectException(SameName::class);
        ($this->handler)(new ProposeNameCorrection('user-1', $this->cardId, 'fr', ' Magicien des Ténèbres '));
    }

    public function test_a_second_pending_proposal_of_the_same_author_card_and_language_is_refused(): void
    {
        ($this->handler)(new ProposeNameCorrection('user-1', $this->cardId, 'fr', 'Magicien Sombre'));

        $this->expectException(CorrectionPending::class);
        ($this->handler)(new ProposeNameCorrection('user-1', $this->cardId, 'fr', 'Autre nom'));
    }

    public function test_another_language_or_another_author_is_accepted(): void
    {
        ($this->handler)(new ProposeNameCorrection('user-1', $this->cardId, 'fr', 'Magicien Sombre'));

        $de = ($this->handler)(new ProposeNameCorrection('user-1', $this->cardId, 'de', 'Dunkler Magier'));
        $other = ($this->handler)(new ProposeNameCorrection('user-2', $this->cardId, 'fr', 'Magicien Sombre'));

        self::assertNotSame($de, $other);
        self::assertCount(2, $this->corrections->ofUser('user-1'));
        self::assertCount(1, $this->corrections->ofUser('user-2'));
    }

    public function test_an_unknown_card_and_an_invalid_name_are_refused(): void
    {
        try {
            ($this->handler)(new ProposeNameCorrection('user-1', 'nope', 'fr', 'Nom'));
            self::fail('expected CardNotFound');
        } catch (CardNotFound) {
        }

        $this->expectException(InvalidCorrectionName::class);
        ($this->handler)(new ProposeNameCorrection('user-1', $this->cardId, 'fr', '   '));
    }
}
