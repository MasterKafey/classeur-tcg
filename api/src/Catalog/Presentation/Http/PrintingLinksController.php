<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http;

use App\Catalog\Application\Query\GetPrintingLinks;
use App\Catalog\Application\Query\PrintingLinks;
use App\Shared\Application\QueryBus;
use App\Shared\Presentation\Http\ProblemDoc;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[OA\Tag(name: 'Catalogue')]
#[ProblemDoc(401, 'Not signed in (unauthenticated).')]
final readonly class PrintingLinksController
{
    public function __construct(private QueryBus $queries)
    {
    }

    #[Route('/api/catalog/printings/{id}/links', name: 'api_catalog_printing_links', methods: ['GET'])]
    #[OA\Get(
        summary: 'Links to the marketplaces for a printing',
        description: 'Cardmarket search and eBay sold listings, built from the card, set and rarity in the given language. cardmarketUrl is null when no Cardmarket page is known for the game.',
    )]
    #[OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))]
    #[OA\Parameter(name: 'language', in: 'query', required: true, schema: new OA\Schema(type: 'string', enum: ['fr', 'en', 'de', 'it', 'es', 'pt']))]
    #[OA\Response(response: 200, description: 'The links.', content: new OA\JsonContent(
        required: ['cardmarketUrl', 'ebayUrl'],
        properties: [
            new OA\Property(property: 'cardmarketUrl', type: 'string', format: 'uri', nullable: true),
            new OA\Property(property: 'ebayUrl', type: 'string', format: 'uri'),
        ],
        type: 'object',
    ))]
    #[ProblemDoc(404, 'Unknown printing (printing_not_found).')]
    #[ProblemDoc(422, 'Language outside fr, en, de, it, es, pt (invalid_language).')]
    public function __invoke(string $id, Request $request): JsonResponse
    {
        /** @var PrintingLinks $links */
        $links = $this->queries->ask(new GetPrintingLinks($id, $request->query->getString('language')));

        return new JsonResponse(['cardmarketUrl' => $links->cardmarketUrl, 'ebayUrl' => $links->ebayUrl]);
    }
}
