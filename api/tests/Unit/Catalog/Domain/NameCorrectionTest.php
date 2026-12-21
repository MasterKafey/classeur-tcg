<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Domain;

use App\Catalog\Domain\CardId;
use App\Catalog\Domain\CorrectionStatus;
use App\Catalog\Domain\Exception\CorrectionAlreadyDecided;
use App\Catalog\Domain\Exception\InvalidCorrectionName;
use App\Catalog\Domain\Exception\InvalidLocalizedNames;
use App\Catalog\Domain\NameCorrection;
use App\Catalog\Domain\NameCorrectionId;
use App\Catalog\Domain\SetId;
use PHPUnit\Framework\TestCase;

final class NameCorrectionTest extends TestCase
{
    private const USER = '0199aaaa-bbbb-7ccc-8ddd-eeeeffff0001';
    private const ADMIN = '0199aaaa-bbbb-7ccc-8ddd-eeeeffff0002';

    private function propose(string $language = 'fr', string $name = 'Magicien Sombre'): NameCorrection
    {
        return NameCorrection::propose(
            NameCorrectionId::generate(),
            CardId::generate(),
            SetId::generate(),
            $language,
            $name,
            self::USER,
            new \DateTimeImmutable('2026-12-21 10:00:00'),
        );
    }

    public function test_a_proposal_is_trimmed_and_pending(): void
    {
        $correction = $this->propose('fr', '  Ève  ');

        self::assertSame('Ève', $correction->proposedName());
        self::assertSame(CorrectionStatus::Pending, $correction->status());
        self::assertSame(self::USER, $correction->proposedBy());
        self::assertSame('fr', $correction->language());
        self::assertNull($correction->decidedBy());
        self::assertNull($correction->decidedAt());
        self::assertNull($correction->acceptedName());
    }

    public function test_blank_or_too_long_or_control_characters_are_rejected(): void
    {
        foreach (['   ', str_repeat('a', 101), "A\u{0007}B"] as $name) {
            try {
                $this->propose('fr', $name);
                self::fail('Expected InvalidCorrectionName for '.json_encode($name));
            } catch (InvalidCorrectionName) {
                $this->addToAssertionCount(1);
            }
        }

        self::assertSame(100, mb_strlen($this->propose('fr', str_repeat('a', 100))->proposedName()));
    }

    public function test_an_unsupported_language_is_rejected(): void
    {
        $this->expectException(InvalidLocalizedNames::class);

        $this->propose('ja');
    }

    public function test_accept_records_the_decision(): void
    {
        $correction = $this->propose();
        $at = new \DateTimeImmutable('2026-12-22 08:00:00');

        $correction->accept(self::ADMIN, '  Magicien Noir ', $at);

        self::assertSame(CorrectionStatus::Accepted, $correction->status());
        self::assertSame(self::ADMIN, $correction->decidedBy());
        self::assertSame($at, $correction->decidedAt());
        self::assertSame('Magicien Noir', $correction->acceptedName());
    }

    public function test_reject_records_the_decision(): void
    {
        $correction = $this->propose();
        $at = new \DateTimeImmutable('2026-12-22 08:00:00');

        $correction->reject(self::ADMIN, $at);

        self::assertSame(CorrectionStatus::Rejected, $correction->status());
        self::assertSame(self::ADMIN, $correction->decidedBy());
        self::assertSame($at, $correction->decidedAt());
        self::assertNull($correction->acceptedName());
    }

    public function test_a_decided_proposal_cannot_be_decided_again(): void
    {
        $correction = $this->propose();
        $correction->accept(self::ADMIN, 'Magicien Noir', new \DateTimeImmutable('2026-12-22 08:00:00'));

        $this->expectException(CorrectionAlreadyDecided::class);

        $correction->reject(self::ADMIN, new \DateTimeImmutable('2026-12-22 09:00:00'));
    }
}
