<?php

declare(strict_types=1);

namespace App\Collection\Application\Query;

use App\Collection\Domain\Port\FollowedSetRepository;
use App\Shared\Application\QueryHandler;

final readonly class IsSetFollowedHandler implements QueryHandler
{
    public function __construct(private FollowedSetRepository $followed)
    {
    }

    public function __invoke(IsSetFollowed $query): bool
    {
        return $this->followed->isFollowed($query->userId, strtolower($query->setId));
    }
}
