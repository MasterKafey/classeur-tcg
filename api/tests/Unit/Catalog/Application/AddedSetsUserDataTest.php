<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Application;

use App\Catalog\Application\EventHandler\OnUserDeletedForgetAddedSets;
use App\Catalog\Application\PersonalData\AddedSetsPersonalData;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;
use App\Catalog\Domain\SetOrigin;
use App\Identity\Domain\Event\UserDeleted;
use App\Identity\Domain\UserId;
use App\Tests\Catalog\InMemory\InMemorySetRepository;
use PHPUnit\Framework\TestCase;

final class AddedSetsUserDataTest extends TestCase
{
    private InMemorySetRepository $sets;

    protected function setUp(): void
    {
        $this->sets = new InMemorySetRepository();
    }

    public function test_the_export_lists_the_sets_the_user_added(): void
    {
        $user = UserId::generate();
        $mine = $this->added('SK2-JP', 'SK2', 'JP', 'Structure Deck: Kaiba Volume 2', 'Set Card Lists:Structure Deck: Kaiba Volume 2 (OCG-JP)', $user->toString());
        $this->added('TKN3', 'TKN3', 'EN', 'Token Pack Version 1.0', 'Set Card Lists:Token Pack Version 1.0 (TCG-EN)', UserId::generate()->toString());
        $contributor = new AddedSetsPersonalData($this->sets);

        self::assertSame('addedSets', $contributor->key());
        self::assertSame([[
            'setId' => $mine->id()->toString(),
            'game' => 'yugioh',
            'code' => 'SK2',
            'name' => 'Structure Deck: Kaiba Volume 2',
            'region' => 'JP',
            'source' => 'yugipedia',
            'reference' => 'Set Card Lists:Structure Deck: Kaiba Volume 2 (OCG-JP)',
        ]], $contributor->export($user->toString()));
    }

    public function test_a_deleted_account_is_forgotten_as_the_author_of_its_sets_which_stay(): void
    {
        $gone = UserId::generate();
        $mine = $this->added('SK2-JP', 'SK2', 'JP', 'Structure Deck: Kaiba Volume 2', 'ref-a', $gone->toString());
        $handler = new OnUserDeletedForgetAddedSets($this->sets);
        $event = new UserDeleted($gone, new \DateTimeImmutable('2026-12-21 12:00:00'));

        $handler($event);
        $handler($event);

        self::assertNull($this->sets->get($mine->id())->addedBy());
        self::assertSame([], (new AddedSetsPersonalData($this->sets))->export($gone->toString()));
    }

    private function added(string $code, string $printed, string $region, string $name, string $reference, string $user): Set
    {
        $set = Set::addOnDemand(SetId::generate(), GameCode::fromString('yugioh'), SetOrigin::Yugipedia, $code, $printed, $region, $name, null, 1, $reference, new \DateTimeImmutable('2026-01-01'), $user);
        $this->sets->add($set);

        return $set;
    }
}
