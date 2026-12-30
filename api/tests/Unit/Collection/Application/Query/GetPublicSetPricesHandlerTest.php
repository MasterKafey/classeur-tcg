<?php

declare(strict_types=1);

namespace App\Tests\Unit\Collection\Application\Query;

use App\Catalog\Application\Query\GetSetSummaries;
use App\Catalog\Application\Query\SetSummary;
use App\Collection\Application\Exception\PublicProfileNotFound;
use App\Collection\Application\Query\GetPublicSetPrices;
use App\Collection\Application\Query\GetPublicSetPricesHandler;
use App\Collection\Application\Query\IsSetFollowed;
use App\Identity\Application\Query\FindPublicProfile;
use App\Identity\Application\Query\PublicProfileView;
use App\Pricing\Application\Query\GetSetPrices;
use App\Pricing\Application\Query\PriceView;
use App\Pricing\Application\Query\SetPrices;
use App\Tests\Collection\FakeQueryBus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GetPublicSetPricesHandlerTest extends TestCase
{
    private const OWNER = '0190a000-0000-7000-8000-000000000001';
    private const SET = '0190b000-0000-7000-8000-000000000001';

    public function test_a_followed_ready_set_of_a_visible_profile_gives_the_price_of_each_printing(): void
    {
        $prices = new SetPrices('2026-12-29', ['p1' => new PriceView('2026-12-29', 120, 80, 150, 110, 115, 130, 150)]);
        $bus = $this->bus(followed: true, status: 'ready', prices: $prices);

        $view = (new GetPublicSetPricesHandler($bus))(new GetPublicSetPrices('etoily', strtoupper(self::SET), null));

        self::assertSame($prices, $view);
        self::assertContainsEquals(new GetSetPrices(self::SET), $bus->asked, 'the canonical set id is asked');
    }

    /**
     * @return iterable<string, array{bool, bool, string, string}>
     */
    public static function hiddenSets(): iterable
    {
        yield 'profile not visible' => [false, true, 'ready', self::SET];
        yield 'set not followed' => [true, false, 'ready', self::SET];
        yield 'set listed' => [true, true, 'listed', self::SET];
        yield 'set syncing' => [true, true, 'syncing', self::SET];
        yield 'set unknown to the catalogue' => [true, true, 'gone', self::SET];
        yield 'malformed set id' => [true, true, 'ready', 'pas-un-uuid'];
    }

    #[DataProvider('hiddenSets')]
    public function test_anything_but_a_followed_ready_set_of_a_visible_profile_is_not_found_and_reads_no_price(bool $visible, bool $followed, string $status, string $setId): void
    {
        $bus = $this->bus(followed: $followed, status: $status, prices: new SetPrices(null, []), visible: $visible);

        try {
            (new GetPublicSetPricesHandler($bus))(new GetPublicSetPrices('etoily', $setId, null));
            self::fail('expected PublicProfileNotFound');
        } catch (PublicProfileNotFound) {
        }
        foreach ($bus->asked as $query) {
            self::assertNotInstanceOf(GetSetPrices::class, $query);
        }
    }

    private function bus(bool $followed, string $status, SetPrices $prices, bool $visible = true): FakeQueryBus
    {
        return new FakeQueryBus([
            FindPublicProfile::class => static fn (FindPublicProfile $q): ?PublicProfileView => $visible && 'etoily' === $q->handle ? new PublicProfileView(self::OWNER, 'etoily', 'Etoily', 'fr') : null,
            IsSetFollowed::class => static fn (IsSetFollowed $q): bool => $followed && self::OWNER === $q->userId,
            GetSetSummaries::class => static fn (GetSetSummaries $q): array => 'gone' === $status ? [] : [new SetSummary(self::SET, 'yugioh', 'AAA', 'Alpha', null, 10, $status)],
            GetSetPrices::class => static fn (GetSetPrices $q): SetPrices => $prices,
        ]);
    }
}
