<?php

declare(strict_types=1);

namespace App\Tests\Unit\Collection\Application\Query;

use App\Collection\Application\Query\GetProgress;
use App\Collection\Application\Query\GetProgressHandler;
use App\Collection\Application\Query\SetProgressView;
use App\Collection\Domain\FollowedSet;
use App\Collection\Domain\Holding;
use App\Collection\Domain\Language;
use App\Tests\Collection\CollectionCatalogFixture as Catalog;
use App\Tests\Collection\InMemory\InMemoryFollowedSetRepository;
use App\Tests\Collection\InMemory\InMemoryHoldingRepository;
use PHPUnit\Framework\TestCase;

final class GetProgressHandlerTest extends TestCase
{
    private const ALICE = '0190a000-0000-7000-8000-000000000001';
    private const BOB = '0190a000-0000-7000-8000-000000000002';

    public function test_progress_of_each_followed_set_by_set_id(): void
    {
        $followed = new InMemoryFollowedSetRepository();
        $holdings = new InMemoryHoldingRepository();
        $catalog = Catalog::catalog();
        $catalog->setCardCount(Catalog::SET, 3);
        // Followed first, listed last (set identifier order).
        $followed->add(new FollowedSet(self::ALICE, Catalog::OTHER_SET, new \DateTimeImmutable('2026-01-01')));
        $followed->add(new FollowedSet(self::ALICE, Catalog::SET, new \DateTimeImmutable('2026-01-02')));
        $followed->add(new FollowedSet(self::BOB, Catalog::SET, new \DateTimeImmutable('2026-01-01')));
        $hold = static function (string $userId, string $printingId, Language $language, string $cardId, int $quantity) use ($holdings): void {
            $holding = Holding::open($userId, $printingId, $language, $cardId, Catalog::SET, new \DateTimeImmutable());
            $holding->apply($quantity, new \DateTimeImmutable());
            $holdings->save($holding);
        };
        $hold(self::ALICE, Catalog::P1_C, Language::French, Catalog::CARD_1, 2);
        $hold(self::ALICE, Catalog::P1_SR, Language::English, Catalog::CARD_1, 1);
        $hold(self::ALICE, Catalog::P2_C, Language::French, Catalog::CARD_2, 1);
        $hold(self::BOB, Catalog::P2_C, Language::French, Catalog::CARD_2, 9);

        $views = (new GetProgressHandler($followed, $holdings, $catalog))(new GetProgress(self::ALICE));

        self::assertEquals([
            new SetProgressView(Catalog::SET, 3, 2, 4, 2),
            new SetProgressView(Catalog::OTHER_SET, 0, 0, 0, 0),
        ], $views);
    }

    public function test_a_set_followed_with_an_uppercase_identifier_is_counted_under_the_lowercase_one(): void
    {
        $followed = new InMemoryFollowedSetRepository();
        $holdings = new InMemoryHoldingRepository();
        $catalog = Catalog::catalog();
        $catalog->setCardCount(Catalog::SET, 3);
        $followed->add(new FollowedSet(self::ALICE, strtoupper(Catalog::SET), new \DateTimeImmutable('2026-01-02')));
        $holding = Holding::open(self::ALICE, Catalog::P1_C, Language::French, Catalog::CARD_1, strtoupper(Catalog::SET), new \DateTimeImmutable());
        $holding->apply(2, new \DateTimeImmutable());
        $holdings->save($holding);

        $views = (new GetProgressHandler($followed, $holdings, $catalog))(new GetProgress(self::ALICE));

        self::assertEquals([new SetProgressView(Catalog::SET, 3, 1, 2, 1)], $views);
    }

    public function test_no_followed_set_asks_nothing(): void
    {
        $catalog = Catalog::catalog();

        $views = (new GetProgressHandler(new InMemoryFollowedSetRepository(), new InMemoryHoldingRepository(), $catalog))(new GetProgress(self::ALICE));

        self::assertSame([], $views);
        self::assertSame([], $catalog->asked);
    }
}
