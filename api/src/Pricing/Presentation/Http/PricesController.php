<?php

declare(strict_types=1);

namespace App\Pricing\Presentation\Http;

use App\Pricing\Application\Query\GetPrintingPriceHistory;
use App\Pricing\Application\Query\GetSetPrices;
use App\Pricing\Application\Query\PrintingPriceHistory;
use App\Pricing\Application\Query\SetPrices;
use App\Shared\Application\QueryBus;
use App\Shared\Domain\Uuid;
use App\Shared\Presentation\Http\Problem;
use App\Shared\Presentation\Http\ProblemDoc;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[OA\Tag(name: 'Cotes')]
#[ProblemDoc(401, 'Not signed in (unauthenticated).')]
final readonly class PricesController
{
    public function __construct(private QueryBus $queries)
    {
    }

    #[Route('/api/pricing/sets/{setId}/prices', name: 'api_pricing_set_prices', methods: ['GET'])]
    #[OA\Get(summary: 'The latest Cardmarket price of each priced printing of a set', description: 'Amounts are integers in euro cents, null when Cardmarket gives nothing. Printings without price are absent; an unknown or unpriced set gives an empty list.')]
    #[OA\Parameter(name: 'setId', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))]
    #[OA\Response(response: 200, description: 'The prices, keyed by printing id.', content: new OA\JsonContent(
        required: ['priceDate', 'prices'],
        properties: [
            new OA\Property(property: 'priceDate', type: 'string', format: 'date', nullable: true, description: 'The most recent price date.'),
            new OA\Property(property: 'prices', type: 'object', additionalProperties: new OA\AdditionalProperties(ref: new Model(type: PriceViewResponse::class))),
        ],
        type: 'object',
    ))]
    #[ProblemDoc(404, 'Malformed set id (not_found).')]
    public function setPrices(string $setId): JsonResponse
    {
        if (!Uuid::isValid($setId)) {
            return Problem::response(404, 'not_found', 'Not found.');
        }

        /** @var SetPrices $result */
        $result = $this->queries->ask(new GetSetPrices($setId));

        // An ArrayObject keeps an empty map an object ({}) instead of a list ([]).
        return new JsonResponse(['priceDate' => $result->priceDate, 'prices' => new \ArrayObject(array_map(PriceViewResponse::fromView(...), $result->prices))]);
    }

    #[Route('/api/pricing/printings/{id}/history', name: 'api_pricing_printing_history', methods: ['GET'])]
    #[OA\Get(summary: 'The price history of a printing', description: 'Ascending by date. An unknown or unpriced printing is a normal case: latest and mapping are null and the history is empty.')]
    #[OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))]
    #[OA\Parameter(name: 'days', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 7, maximum: 730, default: 365))]
    #[OA\Response(response: 200, description: 'The history.', content: new OA\JsonContent(
        required: ['latest', 'history', 'mapping'],
        properties: [
            new OA\Property(property: 'latest', ref: new Model(type: PriceViewResponse::class), nullable: true, description: 'The most recent price, possibly older than the period.'),
            new OA\Property(property: 'history', type: 'array', items: new OA\Items(ref: new Model(type: PriceViewResponse::class))),
            new OA\Property(property: 'mapping', nullable: true, required: ['origin'], properties: [
                new OA\Property(property: 'origin', type: 'string', enum: ['exact', 'heuristic', 'manual']),
            ], type: 'object'),
        ],
        type: 'object',
    ))]
    #[ProblemDoc(404, 'Malformed printing id (not_found).')]
    #[ProblemDoc(422, 'days outside 7 to 730 (invalid_days).')]
    public function history(string $id, Request $request): JsonResponse
    {
        if (!Uuid::isValid($id)) {
            return Problem::response(404, 'not_found', 'Not found.');
        }

        /** @var PrintingPriceHistory $result */
        $result = $this->queries->ask(new GetPrintingPriceHistory($id, $this->days($request)));

        return new JsonResponse([
            'latest' => null === $result->latest ? null : PriceViewResponse::fromView($result->latest),
            'history' => array_map(PriceViewResponse::fromView(...), $result->history),
            'mapping' => null === $result->mappingOrigin ? null : ['origin' => $result->mappingOrigin],
        ]);
    }

    /**
     * The days parameter, 365 when absent. Anything that is not an integer becomes 0, which the query refuses.
     */
    private function days(Request $request): int
    {
        if (!$request->query->has('days')) {
            return 365;
        }
        $days = $request->query->get('days');

        return \is_string($days) && 1 === preg_match('/^-?\d{1,6}$/', $days) ? (int) $days : 0;
    }
}
