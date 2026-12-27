<?php

declare(strict_types=1);

namespace App\Tests\Unit\Collection\Application\Query;

use App\Catalog\Application\Query\SetSummary;
use App\Collection\Application\Exception\PublicProfileNotFound;
use App\Collection\Application\Query\FollowedSetView;
use App\Collection\Application\Query\GetProgress;
use App\Collection\Application\Query\GetPublicProfile;
use App\Collection\Application\Query\GetPublicProfileHandler;
use App\Collection\Application\Query\ListFollowedSets;
use App\Collection\Application\Query\SetProgressView;
use App\Identity\Application\Query\FindPublicProfile;
use App\Identity\Application\Query\PublicProfileView;
use App\Tests\Collection\FakeQueryBus;
use PHPUnit\Framework\TestCase;

final class GetPublicProfileHandlerTest extends TestCase
{
    private const OWNER = '0190a000-0000-7000-8000-000000000001';
    private const VIEWER = '0190a000-0000-7000-8000-000000000002';

    public function test_the_visible_profile_comes_with_the_followed_sets_and_their_progress_by_set(): void
    {
        $profile = new PublicProfileView(self::OWNER, 'etoily', 'Etoily', 'fr');
        $sets = [
            new FollowedSetView(new SetSummary('a', 'yugioh', 'AAA', 'Alpha', null, 10, 'ready'), '2026-02-01T10:00:00+00:00'),
            new FollowedSetView(new SetSummary('b', 'yugioh', 'BBB', 'Beta', null, 5, 'listed'), '2026-02-02T10:00:00+00:00'),
        ];
        $progress = [new SetProgressView('a', 10, 3, 4, 1), new SetProgressView('b', 0, 0, 0, 0)];
        $bus = new FakeQueryBus([
            FindPublicProfile::class => static fn (FindPublicProfile $q): ?PublicProfileView => 'etoily' === $q->handle && self::VIEWER === $q->viewerId ? $profile : null,
            ListFollowedSets::class => static fn (ListFollowedSets $q): array => self::OWNER === $q->userId ? $sets : [],
            GetProgress::class => static fn (GetProgress $q): array => self::OWNER === $q->userId ? $progress : [],
        ]);

        $view = (new GetPublicProfileHandler($bus))(new GetPublicProfile('etoily', self::VIEWER));

        self::assertSame($profile, $view->profile);
        self::assertSame($sets, $view->followedSets);
        self::assertSame(['a' => $progress[0], 'b' => $progress[1]], $view->progress);
    }

    public function test_a_profile_the_visitor_may_not_see_is_not_found_and_nothing_else_is_read(): void
    {
        $bus = new FakeQueryBus([FindPublicProfile::class => static fn (): ?PublicProfileView => null]);

        try {
            (new GetPublicProfileHandler($bus))(new GetPublicProfile('prive', null));
            self::fail('PublicProfileNotFound expected');
        } catch (PublicProfileNotFound) {
        }

        self::assertSame([FindPublicProfile::class], $bus->askedClasses());
    }
}
