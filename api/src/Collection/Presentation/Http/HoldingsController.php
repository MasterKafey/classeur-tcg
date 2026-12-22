<?php

declare(strict_types=1);

namespace App\Collection\Presentation\Http;

use App\Collection\Application\Query\GetSetHoldings;
use App\Collection\Application\Query\HoldingView;
use App\Shared\Application\CurrentUser;
use App\Shared\Application\QueryBus;
use App\Shared\Domain\Uuid;
use App\Shared\Presentation\Http\Problem;
use App\Shared\Presentation\Http\ProblemDoc;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[OA\Tag(name: 'Collection')]
#[ProblemDoc(401, 'Not signed in (unauthenticated).')]
final readonly class HoldingsController
{
    public function __construct(
        private QueryBus $queries,
        private CurrentUser $currentUser,
    ) {
    }

    #[Route('/api/collection/sets/{setId}/holdings', name: 'api_collection_set_holdings', methods: ['GET'])]
    #[OA\Get(summary: 'What the user holds of a set', description: 'Quantities above 0 only, by printing then language; the set does not need to be followed.')]
    #[OA\Parameter(name: 'setId', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))]
    #[OA\Response(response: 200, description: 'The holdings.', content: new OA\JsonContent(type: 'array', items: new OA\Items(ref: new Model(type: HoldingResponse::class))))]
    #[ProblemDoc(404, 'Malformed set id (not_found).')]
    public function ofSet(string $setId): JsonResponse
    {
        if (!Uuid::isValid($setId)) {
            return Problem::response(404, 'not_found', 'Not found.');
        }

        /** @var list<HoldingView> $views */
        $views = $this->queries->ask(new GetSetHoldings($this->currentUser->id(), $setId));

        return new JsonResponse(array_map(HoldingResponse::fromView(...), $views));
    }
}
