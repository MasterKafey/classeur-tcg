<?php

declare(strict_types=1);

namespace App\Collection\Presentation\Http;

use App\Collection\Application\Query\GetShowcase;
use App\Collection\Application\Query\ShowcaseCardView;
use App\Shared\Application\CurrentUser;
use App\Shared\Application\QueryBus;
use App\Shared\Presentation\Http\ProblemDoc;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[OA\Tag(name: 'Collection')]
#[ProblemDoc(401, 'Not signed in (unauthenticated).')]
final readonly class ShowcaseController
{
    public function __construct(
        private QueryBus $queries,
        private CurrentUser $currentUser,
    ) {
    }

    #[Route('/api/collection/showcase', name: 'api_collection_showcase', methods: ['GET'])]
    #[OA\Get(summary: 'The three best cards of the user', description: 'One entry per card, shown by its best printing: priced before unpriced, then dearer, then rarer, then lower number. Printings without a stored image are ignored.')]
    #[OA\Response(response: 200, description: 'The cards, the best first (empty when the user holds none).', content: new OA\JsonContent(ref: new Model(type: ShowcaseResponse::class)))]
    public function showcase(): JsonResponse
    {
        /** @var list<ShowcaseCardView> $views */
        $views = $this->queries->ask(new GetShowcase($this->currentUser->id()));

        return new JsonResponse(ShowcaseResponse::fromViews($views));
    }
}
