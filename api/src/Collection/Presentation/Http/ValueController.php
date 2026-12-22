<?php

declare(strict_types=1);

namespace App\Collection\Presentation\Http;

use App\Collection\Application\Query\CollectionValueView;
use App\Collection\Application\Query\GetCollectionValue;
use App\Collection\Application\Query\GetCollectionValueHistory;
use App\Pricing\Application\Query\ValuePoint;
use App\Shared\Application\CurrentUser;
use App\Shared\Application\QueryBus;
use App\Shared\Domain\Uuid;
use App\Shared\Presentation\Http\Problem;
use App\Shared\Presentation\Http\ProblemDoc;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[OA\Tag(name: 'Collection')]
#[ProblemDoc(401, 'Not signed in (unauthenticated).')]
final readonly class ValueController
{
    public function __construct(
        private QueryBus $queries,
        private CurrentUser $currentUser,
    ) {
    }

    #[Route('/api/collection/value', name: 'api_collection_value', methods: ['GET'])]
    #[OA\Get(summary: 'What the collection is worth', description: 'Amounts are integers in euro cents: the sum of quantity x reference of the latest Cardmarket price, the languages of a printing added together. A printing without price is worth 0 and its copies are counted as unpriced.')]
    #[OA\Response(response: 200, description: 'The value, overall and by set.', content: new OA\JsonContent(ref: new Model(type: CollectionValueResponse::class)))]
    public function value(): JsonResponse
    {
        /** @var CollectionValueView $view */
        $view = $this->queries->ask(new GetCollectionValue($this->currentUser->id()));

        return new JsonResponse(CollectionValueResponse::fromView($view));
    }

    #[Route('/api/collection/value/history', name: 'api_collection_value_history', methods: ['GET'])]
    #[OA\Get(summary: 'What the collection would have been worth, day by day', description: 'Ascending by date: the current quantities times, for each printing, its latest reference price known that day (carried forward). A printing not yet priced that day does not count.')]
    #[OA\Parameter(name: 'days', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 7, maximum: 365, default: 90))]
    #[OA\Parameter(name: 'setId', in: 'query', required: false, description: 'Restricts the holdings to this set.', schema: new OA\Schema(type: 'string', format: 'uuid'))]
    #[OA\Response(response: 200, description: 'The points.', content: new OA\JsonContent(type: 'array', items: new OA\Items(ref: new Model(type: ValuePointResponse::class))))]
    #[ProblemDoc(404, 'Malformed set id (not_found).')]
    #[ProblemDoc(422, 'days outside 7 to 365 (invalid_days).')]
    public function history(Request $request): JsonResponse
    {
        // all(): "setId[]=x" is a list, not a set identifier (get() would answer 400).
        $setId = $request->query->all()['setId'] ?? null;
        if (null !== $setId && (!\is_string($setId) || !Uuid::isValid($setId))) {
            return Problem::response(404, 'not_found', 'Not found.');
        }

        /** @var list<ValuePoint> $points */
        $points = $this->queries->ask(new GetCollectionValueHistory($this->currentUser->id(), $this->days($request), $setId));

        return new JsonResponse(array_map(ValuePointResponse::fromPoint(...), $points));
    }

    /**
     * The days parameter, 90 when absent. Anything that is not an integer becomes 0, which the query refuses.
     */
    private function days(Request $request): int
    {
        if (!$request->query->has('days')) {
            return 90;
        }
        $days = $request->query->get('days');

        return \is_string($days) && 1 === preg_match('/^-?\d{1,6}$/', $days) ? (int) $days : 0;
    }
}
