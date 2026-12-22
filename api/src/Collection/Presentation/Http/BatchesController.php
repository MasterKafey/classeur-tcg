<?php

declare(strict_types=1);

namespace App\Collection\Presentation\Http;

use App\Collection\Application\Command\UndoBatch;
use App\Collection\Application\Query\BatchView;
use App\Collection\Application\Query\ListBatches;
use App\Collection\Domain\BatchId;
use App\Shared\Application\CommandBus;
use App\Shared\Application\CurrentUser;
use App\Shared\Application\QueryBus;
use App\Shared\Domain\Uuid;
use App\Shared\Presentation\Http\Problem;
use App\Shared\Presentation\Http\ProblemDoc;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

#[OA\Tag(name: 'Collection')]
#[ProblemDoc(401, 'Not signed in (unauthenticated).')]
final readonly class BatchesController
{
    private const LIMIT_PATTERN = '/\A[0-9]{1,3}\z/';

    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
        private CurrentUser $currentUser,
        private BatchAnswer $answer,
        private RateLimiterFactoryInterface $collectionWriteLimiter,
    ) {
    }

    #[Route('/api/collection/batches', name: 'api_collection_batches', methods: ['GET'])]
    #[OA\Get(summary: 'The latest batches of the user', description: 'Newest first, with their movements.')]
    #[OA\Parameter(name: 'limit', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 20, maximum: 50, minimum: 1))]
    #[OA\Response(response: 200, description: 'The batches.', content: new OA\JsonContent(type: 'array', items: new OA\Items(ref: new Model(type: BatchResponse::class))))]
    #[ProblemDoc(422, 'limit is not an integer from 1 to 50 (violation on limit: invalid_limit).')]
    public function list(Request $request): JsonResponse
    {
        $limit = ListBatches::DEFAULT_LIMIT;
        if ($request->query->has('limit')) {
            $value = $request->query->get('limit');
            $limit = \is_string($value) && 1 === preg_match(self::LIMIT_PATTERN, $value) ? (int) $value : 0;
            if ($limit < 1 || $limit > ListBatches::MAX_LIMIT) {
                return Problem::violation('limit', 'invalid_limit');
            }
        }

        /** @var list<BatchView> $views */
        $views = $this->queries->ask(new ListBatches($this->currentUser->id(), $limit));

        return new JsonResponse(array_map(BatchResponse::fromView(...), $views));
    }

    #[Route('/api/collection/batches/{id}/undo', name: 'api_collection_undo_batch', methods: ['POST'])]
    #[OA\Post(
        summary: 'Undo a batch',
        description: 'Creates an undo batch giving back, for each movement, the opposite of what it actually applied (stopped at 0). Shares the budget of 120 collection writes per minute.',
    )]
    #[OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))]
    #[OA\Response(response: 201, description: 'The undo batch.', content: new OA\JsonContent(ref: new Model(type: BatchResponse::class)))]
    #[ProblemDoc(404, 'Unknown batch, or a batch of another user (not_found).')]
    #[ProblemDoc(409, 'The batch was already undone (batch_already_undone), or is an undo or an import batch (batch_not_undoable).')]
    #[ProblemDoc(422, 'Giving copies back would exceed 99999 (quantity_limit_reached).')]
    #[ProblemDoc(429, 'Too many writes (too_many_requests).')]
    public function undo(string $id): JsonResponse
    {
        // Counted on every attempt, valid or not.
        $this->collectionWriteLimiter->create($this->currentUser->id())->consume()->ensureAccepted();

        if (!Uuid::isValid($id)) {
            return Problem::response(404, 'not_found', 'Not found.');
        }

        /** @var BatchId $undo */
        $undo = $this->commands->dispatch(new UndoBatch($this->currentUser->id(), BatchId::fromString($id)));

        return $this->answer->created($undo);
    }
}
