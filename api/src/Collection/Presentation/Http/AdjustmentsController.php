<?php

declare(strict_types=1);

namespace App\Collection\Presentation\Http;

use App\Collection\Application\Command\AdjustHolding;
use App\Collection\Application\Command\BatchRecorded;
use App\Shared\Application\CommandBus;
use App\Shared\Application\CurrentUser;
use App\Shared\Domain\Uuid;
use App\Shared\Presentation\Http\Problem;
use App\Shared\Presentation\Http\ProblemDoc;
use App\Shared\Presentation\Http\RequestBody;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

#[OA\Tag(name: 'Collection')]
#[ProblemDoc(401, 'Not signed in (unauthenticated).')]
final readonly class AdjustmentsController
{
    public function __construct(
        private CommandBus $commands,
        private CurrentUser $currentUser,
        private BatchAnswer $answer,
        private RateLimiterFactoryInterface $collectionWriteLimiter,
    ) {
    }

    #[Route('/api/collection/adjustments', name: 'api_collection_adjustments', methods: ['POST'])]
    #[OA\Post(
        summary: 'Add or remove copies of one printing in one language',
        description: 'One adjustment batch. A removal stops at 0 and records the delta actually applied. The same clientRequestId answers the batch already recorded (200) and applies nothing. Shares the budget of 120 collection writes per minute.',
    )]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(required: ['printingId', 'language', 'delta', 'clientRequestId'], properties: [
        new OA\Property(property: 'printingId', type: 'string', format: 'uuid'),
        new OA\Property(property: 'language', type: 'string', enum: ['fr', 'en', 'de', 'it', 'es', 'pt']),
        new OA\Property(property: 'delta', type: 'integer', minimum: -999, maximum: 999, description: 'Never 0.', example: 1),
        new OA\Property(property: 'clientRequestId', type: 'string', format: 'uuid', description: 'Chosen by the interface for each action, sent again when the action is retried.'),
    ]))]
    #[OA\Response(response: 201, description: 'The batch created.', content: new OA\JsonContent(ref: new Model(type: BatchResponse::class)))]
    #[OA\Response(response: 200, description: 'Replayed clientRequestId: the batch recorded the first time.', content: new OA\JsonContent(ref: new Model(type: BatchResponse::class)))]
    #[ProblemDoc(404, 'Unknown printing (not_found).')]
    #[ProblemDoc(409, 'Removing from a quantity of 0 (nothing_to_remove), no batch is created; the clientRequestId was already used by a quick entry (request_id_conflict).')]
    #[ProblemDoc(422, 'A quantity over 99999 (quantity_limit_reached); invalid printingId, language, delta or clientRequestId (validation_failed).')]
    #[ProblemDoc(429, 'Too many writes (too_many_requests).')]
    public function adjust(Request $request): JsonResponse
    {
        // Counted on every attempt, valid or not.
        $this->collectionWriteLimiter->create($this->currentUser->id())->consume()->ensureAccepted();

        $body = RequestBody::fromRequest($request);
        $printingId = $body->string('printingId');
        if (!Uuid::isValid($printingId)) {
            return Problem::violation('printingId', 'invalid_printing_id');
        }
        $clientRequestId = $body->string('clientRequestId');
        if (!Uuid::isValid($clientRequestId)) {
            return Problem::violation('clientRequestId', 'invalid_client_request_id');
        }

        /** @var BatchRecorded $recorded */
        $recorded = $this->commands->dispatch(new AdjustHolding(
            $this->currentUser->id(),
            $printingId,
            $body->string('language'),
            // Anything but a JSON integer is refused as an invalid delta.
            $body->int('delta') ?? 0,
            $clientRequestId,
        ));

        return $this->answer->of($recorded);
    }
}
