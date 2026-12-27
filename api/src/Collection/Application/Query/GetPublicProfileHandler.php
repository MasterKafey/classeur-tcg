<?php

declare(strict_types=1);

namespace App\Collection\Application\Query;

use App\Collection\Application\Exception\PublicProfileNotFound;
use App\Identity\Application\Query\FindPublicProfile;
use App\Identity\Application\Query\PublicProfileView;
use App\Shared\Application\QueryBus;
use App\Shared\Application\QueryHandler;

/**
 * Identity decides whether the visitor may see the profile; nothing of the collection is read otherwise.
 */
final readonly class GetPublicProfileHandler implements QueryHandler
{
    public function __construct(private QueryBus $queries)
    {
    }

    /**
     * @throws PublicProfileNotFound
     */
    public function __invoke(GetPublicProfile $query): PublicProfileSetsView
    {
        /** @var PublicProfileView|null $profile */
        $profile = $this->queries->ask(new FindPublicProfile($query->handle, $query->viewerId));
        if (null === $profile) {
            throw new PublicProfileNotFound();
        }

        /** @var list<FollowedSetView> $followedSets */
        $followedSets = $this->queries->ask(new ListFollowedSets($profile->userId));
        /** @var list<SetProgressView> $progress */
        $progress = $this->queries->ask(new GetProgress($profile->userId));
        $bySet = [];
        foreach ($progress as $setProgress) {
            $bySet[$setProgress->setId] = $setProgress;
        }

        return new PublicProfileSetsView($profile, $followedSets, $bySet);
    }
}
