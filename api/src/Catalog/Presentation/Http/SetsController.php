<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http;

use App\Catalog\Application\Query\GetSet;
use App\Catalog\Application\Query\SearchSets;
use App\Catalog\Application\Query\SetDetail;
use App\Catalog\Application\Query\SetPage;
use App\Shared\Application\QueryBus;
use App\Shared\Presentation\Http\ProblemDoc;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[OA\Tag(name: 'Catalogue')]
#[ProblemDoc(401, 'Not signed in (unauthenticated).')]
final readonly class SetsController
{
    public function __construct(private QueryBus $queries)
    {
    }

    #[Route('/api/catalog/games/{game}/sets', name: 'api_catalog_game_sets', methods: ['GET'])]
    #[OA\Get(summary: 'Search the sets of a game', description: 'At most 25 sets per page, best matches first. A query of fewer than 2 characters lists all the sets, most recent first. Matching ignores case, accents, punctuation, the leading zeros of codes (SD06 is SD6) and the order of the words. X-Has-More tells whether another page follows: ask for it with offset.')]
    #[OA\Parameter(name: 'game', in: 'path', required: true, schema: new OA\Schema(type: 'string', example: 'yugioh'))]
    #[OA\Parameter(name: 'q', in: 'query', description: 'Set code, or words (whole or partial) of its name.', schema: new OA\Schema(type: 'string'))]
    #[OA\Parameter(name: 'offset', in: 'query', description: 'Number of sets to skip.', schema: new OA\Schema(type: 'integer', minimum: 0, default: 0))]
    #[OA\Response(response: 200, description: 'The matching sets.', headers: [new OA\Header(header: 'X-Has-More', description: 'Whether more sets match after these.', schema: new OA\Schema(type: 'string', enum: ['true', 'false']))], content: new OA\JsonContent(type: 'array', items: new OA\Items(ref: new Model(type: SetSummaryResponse::class))))]
    #[ProblemDoc(404, 'Unknown game (not_found).')]
    public function search(string $game, Request $request): JsonResponse
    {
        // Anything but a positive integer reads as the start of the list.
        $offset = $request->query->getString('offset');
        /** @var SetPage $page */
        $page = $this->queries->ask(new SearchSets($game, trim($request->query->getString('q')), ctype_digit($offset) ? (int) $offset : 0));

        return new JsonResponse(
            array_map(SetSummaryResponse::fromSummary(...), $page->sets),
            headers: ['X-Has-More' => $page->hasMore ? 'true' : 'false'],
        );
    }

    #[Route('/api/catalog/sets/{id}', name: 'api_catalog_set', methods: ['GET'])]
    #[OA\Get(summary: 'A set with its cards and their printings', description: 'Cards are sorted by number (natural order).')]
    #[OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))]
    #[OA\Response(response: 200, description: 'The set.', content: new OA\JsonContent(ref: new Model(type: SetDetailResponse::class)))]
    #[ProblemDoc(404, 'Unknown set (not_found).')]
    public function get(string $id): JsonResponse
    {
        /** @var SetDetail $detail */
        $detail = $this->queries->ask(new GetSet($id));

        return new JsonResponse(SetDetailResponse::fromDetail($detail));
    }
}
