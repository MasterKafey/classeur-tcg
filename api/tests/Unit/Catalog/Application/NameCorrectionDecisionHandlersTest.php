<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Application;

use App\Catalog\Application\Command\AcceptNameCorrection;
use App\Catalog\Application\Command\AcceptNameCorrectionHandler;
use App\Catalog\Application\Command\RejectNameCorrection;
use App\Catalog\Application\Command\RejectNameCorrectionHandler;
use App\Catalog\Application\Exception\CorrectionNotFound;
use App\Catalog\Domain\Card;
use App\Catalog\Domain\CorrectionStatus;
use App\Catalog\Domain\Exception\CorrectionAlreadyDecided;
use App\Catalog\Domain\Exception\InvalidCorrectionName;
use App\Catalog\Domain\NameCorrection;
use App\Catalog\Domain\NameCorrectionId;
use App\Tests\Catalog\DetachedCardRepository;
use App\Tests\Catalog\InMemory\InMemoryNameCorrectionRepository;
use App\Tests\Catalog\NameCorrectionFixtures;
use App\Tests\Shared\FrozenClock;
use App\Tests\Shared\ImmediateTransactionalSession;
use PHPUnit\Framework\TestCase;

final class NameCorrectionDecisionHandlersTest extends TestCase
{
    private DetachedCardRepository $cards;
    private InMemoryNameCorrectionRepository $corrections;
    private ImmediateTransactionalSession $transaction;
    private AcceptNameCorrectionHandler $accept;
    private RejectNameCorrectionHandler $reject;
    private Card $card;
    private NameCorrection $correction;

    protected function setUp(): void
    {
        $this->cards = new DetachedCardRepository();
        $this->corrections = new InMemoryNameCorrectionRepository();
        $this->transaction = new ImmediateTransactionalSession();
        $clock = new FrozenClock('2026-12-21 11:00:00');
        $this->accept = new AcceptNameCorrectionHandler($this->cards, $this->corrections, $this->transaction, $clock);
        $this->reject = new RejectNameCorrectionHandler($this->corrections, $clock);

        $set = NameCorrectionFixtures::set();
        $this->card = NameCorrectionFixtures::card($set);
        $this->cards->seed($this->card);
        $this->correction = NameCorrection::propose(NameCorrectionId::generate(), $this->card->id(), $set->id(), 'fr', 'Magicien Sombre', 'user-1', new \DateTimeImmutable('2026-12-21 10:00:00'));
        $this->corrections->save($this->correction);
    }

    public function test_accepting_validates_the_proposed_name_on_the_card_under_the_set_lock(): void
    {
        ($this->accept)(new AcceptNameCorrection($this->correction->id()->toString(), 'admin-1'));

        $card = $this->cards->find($this->card->id());
        self::assertNotNull($card);
        self::assertSame('Magicien Sombre', $card->names()->get('fr'));
        self::assertSame(['fr' => 'Magicien Sombre'], $card->validatedNames());
        self::assertSame(CorrectionStatus::Accepted, $this->correction->status());
        self::assertSame('admin-1', $this->correction->decidedBy());
        self::assertSame('Magicien Sombre', $this->correction->acceptedName());
        self::assertEquals(new \DateTimeImmutable('2026-12-21 11:00:00'), $this->correction->decidedAt());
        self::assertSame(['catalog.set_content.'.$this->card->setId()->toString()], $this->transaction->locks);
    }

    public function test_the_administrator_can_adjust_the_name(): void
    {
        ($this->accept)(new AcceptNameCorrection($this->correction->id()->toString(), 'admin-1', ' Magicien Noir '));

        $card = $this->cards->find($this->card->id());
        self::assertNotNull($card);
        self::assertSame('Magicien Noir', $card->names()->get('fr'));
        self::assertSame('Magicien Noir', $this->correction->acceptedName());
        self::assertSame('Magicien Sombre', $this->correction->proposedName());
    }

    public function test_an_invalid_adjusted_name_changes_nothing(): void
    {
        try {
            ($this->accept)(new AcceptNameCorrection($this->correction->id()->toString(), 'admin-1', ' '));
            self::fail('expected InvalidCorrectionName');
        } catch (InvalidCorrectionName) {
        }

        self::assertSame(CorrectionStatus::Pending, $this->correction->status());
        self::assertSame(0, $this->cards->saves);
    }

    public function test_a_second_acceptance_or_a_refusal_afterwards_is_refused(): void
    {
        ($this->accept)(new AcceptNameCorrection($this->correction->id()->toString(), 'admin-1'));

        try {
            ($this->accept)(new AcceptNameCorrection($this->correction->id()->toString(), 'admin-2'));
            self::fail('expected CorrectionAlreadyDecided');
        } catch (CorrectionAlreadyDecided) {
        }

        $this->expectException(CorrectionAlreadyDecided::class);
        ($this->reject)(new RejectNameCorrection($this->correction->id()->toString(), 'admin-2'));
    }

    public function test_an_unknown_or_malformed_proposal_is_not_found(): void
    {
        try {
            ($this->accept)(new AcceptNameCorrection(NameCorrectionId::generate()->toString(), 'admin-1'));
            self::fail('expected CorrectionNotFound');
        } catch (CorrectionNotFound) {
        }
        try {
            ($this->reject)(new RejectNameCorrection('nope', 'admin-1'));
            self::fail('expected CorrectionNotFound');
        } catch (CorrectionNotFound) {
        }

        $this->expectException(CorrectionNotFound::class);
        ($this->accept)(new AcceptNameCorrection('nope', 'admin-1'));
    }

    public function test_rejecting_leaves_the_card_unchanged(): void
    {
        ($this->reject)(new RejectNameCorrection($this->correction->id()->toString(), 'admin-1'));

        self::assertSame(CorrectionStatus::Rejected, $this->correction->status());
        self::assertSame('admin-1', $this->correction->decidedBy());
        $card = $this->cards->find($this->card->id());
        self::assertNotNull($card);
        self::assertSame('Magicien des Ténèbres', $card->names()->get('fr'));
        self::assertSame([], $card->validatedNames());
        self::assertSame(0, $this->cards->saves);
    }
}
