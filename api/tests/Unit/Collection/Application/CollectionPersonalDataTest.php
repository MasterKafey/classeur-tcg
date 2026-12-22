<?php

declare(strict_types=1);

namespace App\Tests\Unit\Collection\Application;

use App\Catalog\Application\Query\SetSummary;
use App\Collection\Application\PersonalData\CollectionPersonalData;
use App\Collection\Domain\FollowedSet;
use App\Tests\Collection\InMemory\InMemoryFollowedSetRepository;
use App\Tests\Collection\StubSummariesQueryBus;
use PHPUnit\Framework\TestCase;

final class CollectionPersonalDataTest extends TestCase
{
    private const ALICE = '0190a000-0000-7000-8000-000000000001';
    private const BOB = '0190a000-0000-7000-8000-000000000002';

    public function test_export_contains_followed_sets_only_for_the_user(): void
    {
        $followed = new InMemoryFollowedSetRepository();
        $followed->add(new FollowedSet(self::ALICE, 'a', new \DateTimeImmutable()));
        $followed->add(new FollowedSet(self::BOB, 'b', new \DateTimeImmutable()));
        $contributor = new CollectionPersonalData($followed, new StubSummariesQueryBus([
            'a' => new SetSummary('a', 'yugioh', 'MAMO', 'Mystic Armory', null, 10, 'ready'),
            'b' => new SetSummary('b', 'yugioh', 'OTHR', 'Other', null, 10, 'ready'),
        ]));

        self::assertSame('collection', $contributor->key());
        self::assertSame(
            ['followedSets' => [['game' => 'yugioh', 'code' => 'MAMO', 'name' => 'Mystic Armory']]],
            $contributor->export(self::ALICE),
        );
        self::assertSame(['followedSets' => []], $contributor->export('0190a000-0000-7000-8000-000000000003'));
    }

    public function test_followed_sets_are_exported_by_name_then_code_like_the_list(): void
    {
        $followed = new InMemoryFollowedSetRepository();
        foreach (['z', 'b', 'a', 'c'] as $id) {
            $followed->add(new FollowedSet(self::ALICE, $id, new \DateTimeImmutable()));
        }
        $contributor = new CollectionPersonalData($followed, new StubSummariesQueryBus([
            'z' => new SetSummary('z', 'yugioh', 'ZZZ', 'alpha', null, 10, 'ready'),
            'b' => new SetSummary('b', 'yugioh', 'BBB', 'Beta', null, 10, 'ready'),
            'a' => new SetSummary('a', 'yugioh', 'AAA', 'Alpha', null, 10, 'ready'),
            'c' => new SetSummary('c', 'yugioh', 'CCC', 'beta', null, 10, 'ready'),
        ]));

        self::assertSame(
            ['followedSets' => [
                ['game' => 'yugioh', 'code' => 'AAA', 'name' => 'Alpha'],
                ['game' => 'yugioh', 'code' => 'ZZZ', 'name' => 'alpha'],
                ['game' => 'yugioh', 'code' => 'BBB', 'name' => 'Beta'],
                ['game' => 'yugioh', 'code' => 'CCC', 'name' => 'beta'],
            ]],
            $contributor->export(self::ALICE),
        );
    }
}
