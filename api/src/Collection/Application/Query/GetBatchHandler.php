<?php

declare(strict_types=1);

namespace App\Collection\Application\Query;

use App\Collection\Domain\Exception\BatchNotFound;
use App\Collection\Domain\Port\BatchRepository;
use App\Shared\Application\QueryHandler;

final readonly class GetBatchHandler implements QueryHandler
{
    public function __construct(
        private BatchRepository $batches,
        private BatchViews $views,
    ) {
    }

    /**
     * @throws BatchNotFound for an unknown batch or one of another user
     */
    public function __invoke(GetBatch $query): BatchView
    {
        return $this->views->of([$this->batches->get($query->userId, $query->batchId)])[0];
    }
}
