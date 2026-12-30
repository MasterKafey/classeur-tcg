<?php

declare(strict_types=1);

namespace App\Collection\Application\Query;

use App\Catalog\Application\Query\GetSetSummaries;
use App\Catalog\Application\Query\SetSummary;
use App\Collection\Application\Exception\PublicProfileNotFound;
use App\Identity\Application\Query\FindPublicProfile;
use App\Identity\Application\Query\PublicProfileView;
use App\Pricing\Application\Query\GetSetPrices;
use App\Pricing\Application\Query\SetPrices;
use App\Shared\Application\QueryBus;
use App\Shared\Application\QueryHandler;
use App\Shared\Domain\Uuid;

/**
 * The same doors as GetPublicSetHandler: only a ready set the owner of a visible profile follows, every refusal the
 * same PublicProfileNotFound, and no price is read otherwise. The prices are those of the printings, as the owner
 * sees them; the holdings are never priced here (no quantity × price, no total, no history).
 */
final readonly class GetPublicSetPricesHandler implements QueryHandler
{
    private const READY = 'ready';

    public function __construct(private QueryBus $queries)
    {
    }

    /**
     * @throws PublicProfileNotFound
     */
    public function __invoke(GetPublicSetPrices $query): SetPrices
    {
        /** @var PublicProfileView|null $profile */
        $profile = $this->queries->ask(new FindPublicProfile($query->handle, $query->viewerId));
        if (null === $profile || !Uuid::isValid($query->setId)) {
            throw new PublicProfileNotFound();
        }
        $setId = strtolower($query->setId);

        /** @var bool $followed */
        $followed = $this->queries->ask(new IsSetFollowed($profile->userId, $setId));
        if (!$followed) {
            throw new PublicProfileNotFound();
        }

        /** @var list<SetSummary> $summaries */
        $summaries = $this->queries->ask(new GetSetSummaries([$setId]));
        if (1 !== \count($summaries) || self::READY !== $summaries[0]->status) {
            throw new PublicProfileNotFound();
        }

        /** @var SetPrices */
        return $this->queries->ask(new GetSetPrices($setId));
    }
}
