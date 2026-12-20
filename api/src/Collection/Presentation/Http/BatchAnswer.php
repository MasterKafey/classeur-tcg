<?php

declare(strict_types=1);

namespace App\Collection\Presentation\Http;

use App\Collection\Application\Command\BatchRecorded;
use App\Collection\Application\Query\BatchView;
use App\Collection\Application\Query\GetBatch;
use App\Collection\Domain\BatchId;
use App\Shared\Application\CurrentUser;
use App\Shared\Application\QueryBus;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * The answer of a collection write: the batch it created (201) or, for a replayed request, the batch recorded
 * the first time (200).
 */
final readonly class BatchAnswer
{
    public function __construct(
        private QueryBus $queries,
        private CurrentUser $currentUser,
    ) {
    }

    public function of(BatchRecorded $recorded): JsonResponse
    {
        return $this->batch($recorded->batchId, $recorded->replayed ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function created(BatchId $batchId): JsonResponse
    {
        return $this->batch($batchId, Response::HTTP_CREATED);
    }

    private function batch(BatchId $batchId, int $status): JsonResponse
    {
        /** @var BatchView $view */
        $view = $this->queries->ask(new GetBatch($this->currentUser->id(), $batchId));

        return new JsonResponse(BatchResponse::fromView($view), $status);
    }
}
