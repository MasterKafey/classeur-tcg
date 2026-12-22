<?php

declare(strict_types=1);

namespace App\Collection\Presentation\Http;

use App\Collection\Application\Command\BatchRecorded;
use App\Collection\Application\Command\RecordQuickEntry;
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
final readonly class QuickEntriesController
{
    public function __construct(
        private CommandBus $commands,
        private CurrentUser $currentUser,
        private BatchAnswer $answer,
        private RateLimiterFactoryInterface $collectionWriteLimiter,
    ) {
    }

    #[Route('/api/collection/quick-entries', name: 'api_collection_quick_entries', methods: ['POST'])]
    #[OA\Post(
        summary: 'Add the copies a quick-entry text describes',
        description: 'The server reads the text again: one refused piece and nothing is applied. All lines go into one quick_entry batch. The same clientRequestId answers the batch already recorded (200) and applies nothing. Shares the budget of 120 collection writes per minute.',
    )]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(required: ['setId', 'language', 'text', 'clientRequestId'], properties: [
        new OA\Property(property: 'setId', type: 'string', format: 'uuid'),
        new OA\Property(property: 'language', type: 'string', enum: ['fr', 'en', 'de', 'it', 'es', 'pt']),
        new OA\Property(property: 'text', type: 'string', example: '034*2+1sr+003 extend art'),
        new OA\Property(property: 'clientRequestId', type: 'string', format: 'uuid', description: 'Chosen by the interface for each action, sent again when the action is retried.'),
    ]))]
    #[OA\Response(response: 201, description: 'The batch created.', content: new OA\JsonContent(ref: new Model(type: BatchResponse::class)))]
    #[OA\Response(response: 200, description: 'Replayed clientRequestId: the batch recorded the first time.', content: new OA\JsonContent(ref: new Model(type: BatchResponse::class)))]
    #[ProblemDoc(404, 'Unknown set (not_found).')]
    #[ProblemDoc(422, 'Refused pieces, listed in rejected (quick_entry_invalid); more than 4000 characters or 200 pieces (quick_entry_too_long); a quantity over 99999 (quantity_limit_reached); invalid setId, language, text or clientRequestId (validation_failed).', QuickEntryProblemResponse::class)]
    #[ProblemDoc(409, 'The clientRequestId was already used by an adjustment (request_id_conflict).')]
    #[ProblemDoc(429, 'Too many writes (too_many_requests).')]
    public function record(Request $request): JsonResponse
    {
        // Counted on every attempt, valid or not.
        $this->collectionWriteLimiter->create($this->currentUser->id())->consume()->ensureAccepted();

        $body = RequestBody::fromRequest($request);
        $setId = $body->string('setId');
        if (!Uuid::isValid($setId)) {
            return Problem::violation('setId', 'invalid_set_id');
        }
        if (!$body->hasString('text')) {
            return Problem::violation('text', 'invalid_text');
        }
        $clientRequestId = $body->string('clientRequestId');
        if (!Uuid::isValid($clientRequestId)) {
            return Problem::violation('clientRequestId', 'invalid_client_request_id');
        }

        /** @var BatchRecorded $recorded */
        $recorded = $this->commands->dispatch(new RecordQuickEntry(
            $this->currentUser->id(),
            $setId,
            $body->string('language'),
            $body->string('text'),
            $clientRequestId,
        ));

        return $this->answer->of($recorded);
    }
}
