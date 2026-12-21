<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Application;

use App\Catalog\Application\EventHandler\OnUserDeletedRemoveCorrections;
use App\Catalog\Application\PersonalData\CatalogPersonalData;
use App\Catalog\Domain\NameCorrection;
use App\Catalog\Domain\NameCorrectionId;
use App\Identity\Domain\Event\UserDeleted;
use App\Identity\Domain\UserId;
use App\Tests\Catalog\DetachedCardRepository;
use App\Tests\Catalog\InMemory\InMemoryNameCorrectionRepository;
use App\Tests\Catalog\InMemory\InMemorySetRepository;
use App\Tests\Catalog\NameCorrectionFixtures;
use PHPUnit\Framework\TestCase;

final class CatalogUserDataTest extends TestCase
{
    public function test_a_deleted_user_loses_the_proposals_and_the_decisions_are_kept_without_the_admin(): void
    {
        $corrections = new InMemoryNameCorrectionRepository();
        $set = NameCorrectionFixtures::set();
        $card = NameCorrectionFixtures::card($set);
        $gone = UserId::generate();
        $other = UserId::generate();
        $mine = NameCorrection::propose(NameCorrectionId::generate(), $card->id(), $set->id(), 'fr', 'Mien', $gone->toString(), new \DateTimeImmutable('2026-12-21 10:00:00'));
        $theirs = NameCorrection::propose(NameCorrectionId::generate(), $card->id(), $set->id(), 'fr', 'Leur', $other->toString(), new \DateTimeImmutable('2026-12-21 10:01:00'));
        $theirs->reject($gone->toString(), new \DateTimeImmutable('2026-12-21 11:00:00'));
        $corrections->save($mine);
        $corrections->save($theirs);

        $handler = new OnUserDeletedRemoveCorrections($corrections);
        $event = new UserDeleted($gone, new \DateTimeImmutable('2026-12-21 12:00:00'));
        $handler($event);
        $handler($event);

        self::assertNull($corrections->find($mine->id()));
        self::assertNotNull($corrections->find($theirs->id()));
        self::assertNull($theirs->decidedBy());
        self::assertNotNull($theirs->decidedAt());
    }

    public function test_the_export_lists_the_proposals_of_the_user_only(): void
    {
        $corrections = new InMemoryNameCorrectionRepository();
        $cards = new DetachedCardRepository();
        $sets = new InMemorySetRepository();
        $set = NameCorrectionFixtures::set('LOB');
        $sets->save($set);
        $card = NameCorrectionFixtures::card($set, '005');
        $cards->seed($card);
        $mine = NameCorrection::propose(NameCorrectionId::generate(), $card->id(), $set->id(), 'fr', 'Magicien Sombre', 'user-1', new \DateTimeImmutable('2026-12-21 10:00:00+00:00'));
        $mine->accept('admin-1', 'Magicien Sombre', new \DateTimeImmutable('2026-12-21 11:00:00+00:00'));
        $corrections->save($mine);
        $corrections->save(NameCorrection::propose(NameCorrectionId::generate(), $card->id(), $set->id(), 'de', 'Fremd', 'user-2', new \DateTimeImmutable('2026-12-21 10:00:00+00:00')));
        $contributor = new CatalogPersonalData($corrections, $cards, $sets);

        self::assertSame('nameCorrections', $contributor->key());
        self::assertSame(
            [[
                'cardId' => $card->id()->toString(),
                'setCode' => 'LOB',
                'cardNumber' => '005',
                'language' => 'fr',
                'proposedName' => 'Magicien Sombre',
                'status' => 'accepted',
                'proposedAt' => '2026-12-21T10:00:00+00:00',
                'decidedAt' => '2026-12-21T11:00:00+00:00',
            ]],
            $contributor->export('user-1'),
        );
        self::assertSame([], $contributor->export('nobody'));
    }
}
