<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http;

use App\Catalog\Application\Query\ListGames;
use App\Shared\Application\QueryBus;
use App\Shared\Presentation\Http\ProblemDoc;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[OA\Tag(name: 'Catalogue')]
#[ProblemDoc(401, 'Not signed in (unauthenticated).')]
final readonly class GamesController
{
    public function __construct(private QueryBus $queries)
    {
    }

    #[Route('/api/catalog/games', name: 'api_catalog_games', methods: ['GET'])]
    #[OA\Get(summary: 'List the supported games')]
    #[OA\Response(response: 200, description: 'The games.', content: new OA\JsonContent(type: 'array', items: new OA\Items(
        required: ['code', 'name'],
        properties: [
            new OA\Property(property: 'code', type: 'string', example: 'yugioh'),
            new OA\Property(property: 'name', type: 'string', example: 'Yu-Gi-Oh!'),
        ],
        type: 'object',
    )))]
    public function __invoke(): JsonResponse
    {
        return new JsonResponse($this->queries->ask(new ListGames()));
    }
}
