<?php

declare(strict_types=1);

namespace App\Collection\Presentation\Http;

use App\Collection\Application\Command\FollowSet;
use App\Collection\Application\Command\UnfollowSet;
use App\Collection\Application\Query\FollowedSetView;
use App\Collection\Application\Query\IsSetFollowed;
use App\Collection\Application\Query\ListFollowedSets;
use App\Shared\Application\CommandBus;
use App\Shared\Application\CurrentUser;
use App\Shared\Application\QueryBus;
use App\Shared\Domain\Uuid;
use App\Shared\Presentation\Http\Problem;
use App\Shared\Presentation\Http\ProblemDoc;
use App\Shared\Presentation\Http\RequestBody;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

#[OA\Tag(name: 'Collection')]
#[ProblemDoc(401, 'Not signed in (unauthenticated).')]
final readonly class FollowedSetsController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
        private CurrentUser $currentUser,
        private RateLimiterFactoryInterface $followSetLimiter,
    ) {
    }

    #[Route('/api/collection/followed-sets', name: 'api_collection_followed_sets', methods: ['GET'])]
    #[OA\Get(summary: 'The sets the user follows', description: 'Sorted by name, with the synchronisation status of each set.')]
    #[OA\Response(response: 200, description: 'The followed sets.', content: new OA\JsonContent(type: 'array', items: new OA\Items(ref: new Model(type: FollowedSetResponse::class))))]
    public function list(): JsonResponse
    {
        /** @var list<FollowedSetView> $views */
        $views = $this->queries->ask(new ListFollowedSets($this->currentUser->id()));

        return new JsonResponse(array_map(FollowedSetResponse::fromView(...), $views));
    }

    #[Route('/api/collection/followed-sets', name: 'api_collection_follow_set', methods: ['POST'])]
    #[OA\Post(summary: 'Follow a set', description: 'Idempotent. Asks the catalogue to load the set when it is not loaded yet. At most 300 sets, 30 attempts per hour (following again a set already followed is not counted).')]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(required: ['setId'], properties: [
        new OA\Property(property: 'setId', type: 'string', format: 'uuid'),
    ]))]
    #[OA\Response(response: 204, description: 'The set is followed.')]
    #[ProblemDoc(404, 'Unknown set (not_found).')]
    #[ProblemDoc(409, 'The user follows 300 sets already (follow_limit_reached).')]
    #[ProblemDoc(422, 'Missing or malformed set id (violation on setId: invalid_set_id).')]
    #[ProblemDoc(429, 'Too many attempts (too_many_requests).')]
    public function follow(Request $request): Response
    {
        $setId = RequestBody::fromRequest($request)->string('setId');
        // Counted on every attempt, valid or not, except following again a set that is already followed
        // (nothing is asked of the catalogue then).
        if (!$this->alreadyFollowed($setId)) {
            $this->followSetLimiter->create($this->currentUser->id())->consume()->ensureAccepted();
        }
        if (!Uuid::isValid($setId)) {
            return Problem::violation('setId', 'invalid_set_id');
        }

        $this->commands->dispatch(new FollowSet($this->currentUser->id(), $setId));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    private function alreadyFollowed(string $setId): bool
    {
        if (!Uuid::isValid($setId)) {
            return false;
        }

        /** @var bool $followed */
        $followed = $this->queries->ask(new IsSetFollowed($this->currentUser->id(), $setId));

        return $followed;
    }

    #[Route('/api/collection/followed-sets/{setId}', name: 'api_collection_unfollow_set', methods: ['DELETE'])]
    #[OA\Delete(summary: 'Stop following a set', description: 'Idempotent. The content already loaded stays in the catalogue.')]
    #[OA\Parameter(name: 'setId', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))]
    #[OA\Response(response: 204, description: 'The set is not followed.')]
    #[ProblemDoc(404, 'Malformed set id (not_found).')]
    public function unfollow(string $setId): Response
    {
        if (!Uuid::isValid($setId)) {
            return Problem::response(404, 'not_found', 'Not found.');
        }

        $this->commands->dispatch(new UnfollowSet($this->currentUser->id(), $setId));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
