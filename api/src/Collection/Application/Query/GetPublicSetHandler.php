<?php

declare(strict_types=1);

namespace App\Collection\Application\Query;

use App\Catalog\Application\Query\GetSet;
use App\Catalog\Application\Query\SetDetail;
use App\Catalog\Domain\Exception\SetNotFound;
use App\Collection\Application\Exception\PublicProfileNotFound;
use App\Identity\Application\Query\FindPublicProfile;
use App\Identity\Application\Query\PublicProfileView;
use App\Shared\Application\QueryBus;
use App\Shared\Application\QueryHandler;
use App\Shared\Domain\Uuid;

/**
 * Only a ready set the owner follows can be opened: holding cards of a set is not showing it. Every refusal
 * is the same PublicProfileNotFound.
 */
final readonly class GetPublicSetHandler implements QueryHandler
{
    private const READY = 'ready';

    public function __construct(private QueryBus $queries)
    {
    }

    /**
     * @throws PublicProfileNotFound
     */
    public function __invoke(GetPublicSet $query): PublicSetView
    {
        /** @var PublicProfileView|null $profile */
        $profile = $this->queries->ask(new FindPublicProfile($query->handle, $query->viewerId));
        if (null === $profile || !Uuid::isValid($query->setId)) {
            throw new PublicProfileNotFound();
        }

        /** @var bool $followed */
        $followed = $this->queries->ask(new IsSetFollowed($profile->userId, $query->setId));
        if (!$followed) {
            throw new PublicProfileNotFound();
        }

        try {
            /** @var SetDetail $detail */
            $detail = $this->queries->ask(new GetSet($query->setId));
        } catch (SetNotFound $e) {
            throw new PublicProfileNotFound(previous: $e);
        }
        if (self::READY !== $detail->summary->status) {
            throw new PublicProfileNotFound();
        }

        /** @var list<HoldingView> $holdings */
        $holdings = $this->queries->ask(new GetSetHoldings($profile->userId, $query->setId));

        return new PublicSetView($detail, $holdings);
    }
}
