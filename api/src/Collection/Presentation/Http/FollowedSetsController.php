<?php

declare(strict_types=1);

namespace App\Collection\Presentation\Http;

use App\Collection\Application\Command\FollowSet;
use App\Collection\Application\Command\UnfollowSet;
use App\Collection\Application\Query\FollowedSetView;
use App\Collection\Application\Query\ListFollowedSets;
use App\Identity\Infrastructure\Security\SecurityUser;
use App\Shared\Application\CommandBus;
use App\Shared\Application\QueryBus;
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
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[OA\Tag(name: 'Collection')]
#[ProblemDoc(401, 'Not signed in (unauthenticated).')]
final readonly class FollowedSetsController
{
    private const UUID_PATTERN = '/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/i';

    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
        private RateLimiterFactoryInterface $followSetLimiter,
    ) {
    }

    #[Route('/api/collection/followed-sets', name: 'api_collection_followed_sets', methods: ['GET'])]
    #[OA\Get(summary: 'The sets the user follows', description: 'Sorted by name, with the synchronisation status of each set.')]
    #[OA\Response(response: 200, description: 'The followed sets.', content: new OA\JsonContent(type: 'array', items: new OA\Items(ref: new Model(type: FollowedSetResponse::class))))]
    public function list(#[CurrentUser] SecurityUser $user): JsonResponse
    {
        /** @var list<FollowedSetView> $views */
        $views = $this->queries->ask(new ListFollowedSets($user->id()));

        return new JsonResponse(array_map(FollowedSetResponse::fromView(...), $views));
    }

    #[Route('/api/collection/followed-sets', name: 'api_collection_follow_set', methods: ['POST'])]
    #[OA\Post(summary: 'Follow a set', description: 'Idempotent. Asks the catalogue to load the set when it is not loaded yet. At most 300 sets, 30 attempts per hour.')]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(required: ['setId'], properties: [
        new OA\Property(property: 'setId', type: 'string', format: 'uuid'),
    ]))]
    #[OA\Response(response: 204, description: 'The set is followed.')]
    #[ProblemDoc(404, 'Unknown set (not_found).')]
    #[ProblemDoc(409, 'The user follows 300 sets already (follow_limit_reached).')]
    #[ProblemDoc(422, 'Missing or malformed set id (violation on setId: invalid_set_id).')]
    #[ProblemDoc(429, 'Too many attempts (too_many_requests).')]
    public function follow(Request $request, #[CurrentUser] SecurityUser $user): Response
    {
        // Counted on every attempt, valid or not.
        $this->followSetLimiter->create($user->id())->consume()->ensureAccepted();

        $setId = RequestBody::fromRequest($request)->string('setId');
        if (!$this->isUuid($setId)) {
            return Problem::violation('setId', 'invalid_set_id');
        }

        $this->commands->dispatch(new FollowSet($user->id(), $setId));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/api/collection/followed-sets/{setId}', name: 'api_collection_unfollow_set', methods: ['DELETE'])]
    #[OA\Delete(summary: 'Stop following a set', description: 'Idempotent. The content already loaded stays in the catalogue.')]
    #[OA\Parameter(name: 'setId', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))]
    #[OA\Response(response: 204, description: 'The set is not followed.')]
    #[ProblemDoc(404, 'Malformed set id (not_found).')]
    public function unfollow(string $setId, #[CurrentUser] SecurityUser $user): Response
    {
        if (!$this->isUuid($setId)) {
            return Problem::response(404, 'not_found', 'Not found.');
        }

        $this->commands->dispatch(new UnfollowSet($user->id(), $setId));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    private function isUuid(string $value): bool
    {
        return 1 === preg_match(self::UUID_PATTERN, $value);
    }
}
