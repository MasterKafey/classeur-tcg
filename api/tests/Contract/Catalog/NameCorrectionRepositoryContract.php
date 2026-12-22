<?php

declare(strict_types=1);

namespace App\Tests\Contract\Catalog;

use App\Catalog\Domain\CardId;
use App\Catalog\Domain\CorrectionStatus;
use App\Catalog\Domain\NameCorrection;
use App\Catalog\Domain\NameCorrectionId;
use App\Catalog\Domain\Port\NameCorrectionRepository;
use App\Catalog\Domain\SetId;

/**
 * Behaviour every NameCorrectionRepository implementation must honour (in-memory and Doctrine alike).
 */
trait NameCorrectionRepositoryContract
{
    private const USER_A = '0199aaaa-bbbb-7ccc-8ddd-eeeeffff0001';
    private const USER_B = '0199aaaa-bbbb-7ccc-8ddd-eeeeffff0002';
    private const ADMIN = '0199aaaa-bbbb-7ccc-8ddd-eeeeffff0003';

    abstract protected function correctionRepository(): NameCorrectionRepository;

    /**
     * Forgets what the repository holds in memory so that the next read goes to the storage (no-op in memory).
     */
    protected function detach(): void
    {
    }

    private function proposal(string $user, ?CardId $card = null, string $language = 'fr', string $at = '2026-12-21 10:00:00', string $name = 'Magicien Sombre'): NameCorrection
    {
        return NameCorrection::propose(
            NameCorrectionId::generate(),
            $card ?? CardId::generate(),
            SetId::generate(),
            $language,
            $name,
            $user,
            new \DateTimeImmutable($at),
        );
    }

    public function test_a_correction_survives_a_round_trip(): void
    {
        $repository = $this->correctionRepository();
        $correction = $this->proposal(self::USER_A);
        $correction->accept(self::ADMIN, 'Magicien Noir', new \DateTimeImmutable('2026-12-22 08:00:00'));
        $repository->save($correction);
        $this->detach();

        $found = $repository->find($correction->id());

        self::assertNotNull($found);
        self::assertTrue($found->id()->equals($correction->id()));
        self::assertTrue($found->cardId()->equals($correction->cardId()));
        self::assertTrue($found->setId()->equals($correction->setId()));
        self::assertSame('fr', $found->language());
        self::assertSame('Magicien Sombre', $found->proposedName());
        self::assertSame(self::USER_A, $found->proposedBy());
        self::assertEquals(new \DateTimeImmutable('2026-12-21 10:00:00'), $found->proposedAt());
        self::assertSame(CorrectionStatus::Accepted, $found->status());
        self::assertSame(self::ADMIN, $found->decidedBy());
        self::assertEquals(new \DateTimeImmutable('2026-12-22 08:00:00'), $found->decidedAt());
        self::assertSame('Magicien Noir', $found->acceptedName());
        self::assertNull($repository->find(NameCorrectionId::generate()));
    }

    public function test_has_pending_is_true_only_for_a_pending_proposal_of_this_user_card_and_language(): void
    {
        $repository = $this->correctionRepository();
        $card = CardId::generate();
        $correction = $this->proposal(self::USER_A, $card);
        $repository->save($correction);

        self::assertTrue($repository->hasPending(self::USER_A, $card, 'fr'));
        self::assertFalse($repository->hasPending(self::USER_B, $card, 'fr'));
        self::assertFalse($repository->hasPending(self::USER_A, CardId::generate(), 'fr'));
        self::assertFalse($repository->hasPending(self::USER_A, $card, 'de'));

        $correction->reject(self::ADMIN, new \DateTimeImmutable('2026-12-22 08:00:00'));
        $repository->save($correction);

        self::assertFalse($repository->hasPending(self::USER_A, $card, 'fr'));
    }

    public function test_page_filters_counts_and_sorts_newest_first(): void
    {
        $repository = $this->correctionRepository();
        $oldest = $this->proposal(self::USER_A, null, 'fr', '2026-12-01 10:00:00');
        $middle = $this->proposal(self::USER_A, null, 'fr', '2026-12-02 10:00:00');
        $newest = $this->proposal(self::USER_B, null, 'de', '2026-12-03 10:00:00');
        $middle->reject(self::ADMIN, new \DateTimeImmutable('2026-12-04 10:00:00'));
        foreach ([$oldest, $middle, $newest] as $correction) {
            $repository->save($correction);
        }
        $this->detach();

        $all = $repository->page(null, 1, 2);
        self::assertSame(3, $all['total']);
        self::assertSame([$newest->id()->toString(), $middle->id()->toString()], $this->ids($all['items']));

        $second = $repository->page(null, 2, 2);
        self::assertSame(3, $second['total']);
        self::assertSame([$oldest->id()->toString()], $this->ids($second['items']));

        $pending = $repository->page(CorrectionStatus::Pending, 1, 10);
        self::assertSame(2, $pending['total']);
        self::assertSame([$newest->id()->toString(), $oldest->id()->toString()], $this->ids($pending['items']));

        $rejected = $repository->page(CorrectionStatus::Rejected, 1, 10);
        self::assertSame(1, $rejected['total']);

        self::assertSame(0, $repository->page(CorrectionStatus::Accepted, 1, 10)['total']);
    }

    public function test_of_user_and_remove_of_user(): void
    {
        $repository = $this->correctionRepository();
        $first = $this->proposal(self::USER_A, null, 'fr', '2026-12-01 10:00:00');
        $second = $this->proposal(self::USER_A, null, 'en', '2026-12-02 10:00:00');
        $other = $this->proposal(self::USER_B);
        foreach ([$first, $second, $other] as $correction) {
            $repository->save($correction);
        }
        $this->detach();

        self::assertSame([$second->id()->toString(), $first->id()->toString()], $this->ids($repository->ofUser(self::USER_A)));

        $repository->removeOfUser(self::USER_A);
        $repository->removeOfUser(self::USER_A);

        self::assertSame([], $repository->ofUser(self::USER_A));
        self::assertNull($repository->find($first->id()));
        self::assertNotNull($repository->find($other->id()));
    }

    public function test_forget_decider_clears_only_the_decider(): void
    {
        $repository = $this->correctionRepository();
        $decided = $this->proposal(self::USER_A);
        $decided->accept(self::ADMIN, 'Magicien Noir', new \DateTimeImmutable('2026-12-22 08:00:00'));
        $untouched = $this->proposal(self::USER_B);
        $repository->save($decided);
        $repository->save($untouched);

        $repository->forgetDecider(self::ADMIN);

        $found = $repository->find($decided->id());
        self::assertNotNull($found);
        self::assertNull($found->decidedBy());
        self::assertSame(CorrectionStatus::Accepted, $found->status());
        self::assertSame('Magicien Noir', $found->acceptedName());
        self::assertEquals(new \DateTimeImmutable('2026-12-22 08:00:00'), $found->decidedAt());
        self::assertSame(self::USER_A, $found->proposedBy());
        self::assertSame(CorrectionStatus::Pending, $repository->find($untouched->id())?->status());
    }

    /**
     * @param list<NameCorrection> $corrections
     *
     * @return list<string>
     */
    private function ids(array $corrections): array
    {
        return array_map(static fn (NameCorrection $correction): string => $correction->id()->toString(), $corrections);
    }
}
