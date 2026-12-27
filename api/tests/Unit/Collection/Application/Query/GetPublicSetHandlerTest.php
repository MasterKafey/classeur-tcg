<?php

declare(strict_types=1);

namespace App\Tests\Unit\Collection\Application\Query;

use App\Catalog\Application\Query\GetSet;
use App\Catalog\Application\Query\SetDetail;
use App\Catalog\Application\Query\SetSummary;
use App\Catalog\Domain\Exception\SetNotFound;
use App\Collection\Application\Exception\PublicProfileNotFound;
use App\Collection\Application\Query\GetPublicSet;
use App\Collection\Application\Query\GetPublicSetHandler;
use App\Collection\Application\Query\GetSetHoldings;
use App\Collection\Application\Query\HoldingView;
use App\Collection\Application\Query\IsSetFollowed;
use App\Identity\Application\Query\FindPublicProfile;
use App\Identity\Application\Query\PublicProfileView;
use App\Tests\Collection\FakeQueryBus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GetPublicSetHandlerTest extends TestCase
{
    private const OWNER = '0190a000-0000-7000-8000-000000000001';
    private const SET = '0190b000-0000-7000-8000-000000000001';

    public function test_a_followed_ready_set_gives_its_detail_and_the_owners_holdings(): void
    {
        $detail = new SetDetail(new SetSummary(self::SET, 'yugioh', 'AAA', 'Alpha', null, 10, 'ready'), []);
        $holdings = [new HoldingView('p1', 'fr', 2)];
        $bus = $this->bus(followed: true, detail: $detail, holdings: $holdings);

        $view = (new GetPublicSetHandler($bus))(new GetPublicSet('etoily', strtoupper(self::SET), null));

        self::assertSame($detail, $view->set);
        self::assertSame($holdings, $view->holdings);
    }

    /**
     * @return iterable<string, array{bool, bool, string, string}>
     */
    public static function hiddenSets(): iterable
    {
        yield 'profile not visible' => [false, true, 'ready', self::SET];
        yield 'set not followed' => [true, false, 'ready', self::SET];
        yield 'set listed' => [true, true, 'listed', self::SET];
        yield 'set queued' => [true, true, 'queued', self::SET];
        yield 'set syncing' => [true, true, 'syncing', self::SET];
        yield 'set failed' => [true, true, 'failed', self::SET];
        yield 'set unknown to the catalogue' => [true, true, 'gone', self::SET];
        yield 'malformed set id' => [true, true, 'ready', 'pas-un-uuid'];
    }

    #[DataProvider('hiddenSets')]
    public function test_anything_but_a_followed_ready_set_of_a_visible_profile_is_not_found(bool $visible, bool $followed, string $status, string $setId): void
    {
        $detail = 'gone' === $status ? null : new SetDetail(new SetSummary(self::SET, 'yugioh', 'AAA', 'Alpha', null, 10, $status), []);
        $bus = $this->bus(followed: $followed, detail: $detail, holdings: [new HoldingView('p1', 'fr', 2)], visible: $visible);

        $this->expectException(PublicProfileNotFound::class);

        (new GetPublicSetHandler($bus))(new GetPublicSet('etoily', $setId, null));
    }

    /**
     * @param list<HoldingView> $holdings
     */
    private function bus(bool $followed, ?SetDetail $detail, array $holdings, bool $visible = true): FakeQueryBus
    {
        return new FakeQueryBus([
            FindPublicProfile::class => static fn (FindPublicProfile $q): ?PublicProfileView => $visible && 'etoily' === $q->handle ? new PublicProfileView(self::OWNER, 'etoily', 'Etoily', 'fr') : null,
            IsSetFollowed::class => static fn (IsSetFollowed $q): bool => $followed && self::OWNER === $q->userId,
            GetSet::class => static fn (GetSet $q): SetDetail => $detail ?? throw new SetNotFound(),
            GetSetHoldings::class => static fn (GetSetHoldings $q): array => self::OWNER === $q->userId ? $holdings : [],
        ]);
    }
}
