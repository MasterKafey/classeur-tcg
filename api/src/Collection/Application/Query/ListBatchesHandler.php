<?php

declare(strict_types=1);

namespace App\Collection\Application\Query;

use App\Collection\Domain\Port\BatchRepository;
use App\Shared\Application\QueryHandler;

final readonly class ListBatchesHandler implements QueryHandler
{
    public function __construct(
        private BatchRepository $batches,
        private BatchViews $views,
    ) {
    }

    /**
     * @return list<BatchView> newest first
     */
    public function __invoke(ListBatches $query): array
    {
        return $this->views->of($this->batches->recent($query->userId, $query->limit));
    }
}
