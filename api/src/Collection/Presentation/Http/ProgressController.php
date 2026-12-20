<?php

declare(strict_types=1);

namespace App\Collection\Presentation\Http;

use App\Collection\Application\Query\GetProgress;
use App\Collection\Application\Query\SetProgressView;
use App\Shared\Application\CurrentUser;
use App\Shared\Application\QueryBus;
use App\Shared\Presentation\Http\ProblemDoc;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[OA\Tag(name: 'Collection')]
#[ProblemDoc(401, 'Not signed in (unauthenticated).')]
final readonly class ProgressController
{
    public function __construct(
        private QueryBus $queries,
        private CurrentUser $currentUser,
    ) {
    }

    #[Route('/api/collection/progress', name: 'api_collection_progress', methods: ['GET'])]
    #[OA\Get(summary: 'The progress of the user in each followed set', description: 'One entry per followed set, by set id.')]
    #[OA\Response(response: 200, description: 'The progress.', content: new OA\JsonContent(type: 'array', items: new OA\Items(ref: new Model(type: SetProgressResponse::class))))]
    public function progress(): JsonResponse
    {
        /** @var list<SetProgressView> $views */
        $views = $this->queries->ask(new GetProgress($this->currentUser->id()));

        return new JsonResponse(array_map(SetProgressResponse::fromView(...), $views));
    }
}
