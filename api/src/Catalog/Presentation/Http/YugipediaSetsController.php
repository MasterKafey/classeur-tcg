<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http;

use App\Catalog\Application\Command\AddOnDemandSet;
use App\Catalog\Application\Query\GetSetSummaries;
use App\Catalog\Application\Query\LookUpOnDemandSets;
use App\Catalog\Application\Query\OnDemandSetView;
use App\Catalog\Application\Query\SetSummary;
use App\Shared\Application\CommandBus;
use App\Shared\Application\CurrentUser;
use App\Shared\Application\QueryBus;
use App\Shared\Presentation\Http\ProblemDoc;
use App\Shared\Presentation\Http\RequestBody;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The Yu-Gi-Oh! sets YGOPRODeck does not list, added from Yugipedia by any signed-in user (a confirmed account):
 * looked up, then added (listed: its cards are loaded by the worker once someone follows it). Both are limited per
 * user; the additions also for all users together, per day.
 */
#[OA\Tag(name: 'Catalogue')]
#[ProblemDoc(401, 'Not signed in (unauthenticated).')]
final readonly class YugipediaSetsController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
        private CurrentUser $currentUser,
        private RateLimiterFactoryInterface $yugipediaLookupLimiter,
        private RateLimiterFactoryInterface $yugipediaAddLimiter,
        private RateLimiterFactoryInterface $yugipediaAddGlobalLimiter,
    ) {
    }

    #[Route('/api/catalog/games/{game}/yugipedia-sets', name: 'api_catalog_yugipedia_sets_look_up', methods: ['GET'])]
    #[OA\Get(summary: 'Look up sets on Yugipedia', description: 'A set code (SK2, TKN3) or a Yugipedia page name. One set, several when the code is shared (TKN3, TKN4), none when nothing matches; each says whether it can be added or which set of the catalogue it already is. 60 lookups per hour.')]
    #[OA\Parameter(name: 'game', in: 'path', required: true, schema: new OA\Schema(type: 'string', example: 'yugioh'))]
    #[OA\Parameter(name: 'q', in: 'query', required: true, description: 'Set code or Yugipedia page name (at most 150 characters).', schema: new OA\Schema(type: 'string', maxLength: 150))]
    #[OA\Response(response: 200, description: 'The sets found.', content: new OA\JsonContent(type: 'array', items: new OA\Items(ref: new Model(type: YugipediaSetResponse::class))))]
    #[ProblemDoc(404, 'Unknown game, or a game without Yugipedia (not_found).')]
    #[ProblemDoc(429, 'Too many lookups (too_many_requests).')]
    #[ProblemDoc(503, 'Yugipedia cannot be read (source_unavailable).')]
    public function lookUp(string $game, Request $request): JsonResponse
    {
        $this->yugipediaLookupLimiter->create($this->currentUser->id())->consume()->ensureAccepted();

        /** @var list<OnDemandSetView> $views */
        $views = $this->queries->ask(new LookUpOnDemandSets($game, $request->query->getString('q')));

        return new JsonResponse(array_map(YugipediaSetResponse::fromView(...), $views));
    }

    #[Route('/api/catalog/games/{game}/yugipedia-sets', name: 'api_catalog_yugipedia_sets_add', methods: ['POST'])]
    #[OA\Post(summary: 'Add a set from Yugipedia', description: 'The set found under the reference given by the lookup, read again from Yugipedia. The set is listed: its cards are loaded when someone follows it, like any listed set. 10 additions per hour and per user, 50 per day for all users.')]
    #[OA\Parameter(name: 'game', in: 'path', required: true, schema: new OA\Schema(type: 'string', example: 'yugioh'))]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(required: ['reference'], properties: [
        new OA\Property(property: 'reference', type: 'string', maxLength: 255, example: 'Set Card Lists:Structure Deck: Kaiba Volume 2 (OCG-JP)'),
    ]))]
    #[OA\Response(response: 201, description: 'The set added.', content: new OA\JsonContent(ref: new Model(type: SetSummaryResponse::class)))]
    #[ProblemDoc(404, 'Unknown game or game without Yugipedia (not_found); the reference names no set with a card list (yugipedia_set_not_found).')]
    #[ProblemDoc(409, 'The catalogue already holds the set (set_exists, with setId).')]
    #[ProblemDoc(422, 'The set cannot be added: more than 1000 cards (too_many_cards), no numbered card (no_cards), code unfit for the catalogue (unfit_code).')]
    #[ProblemDoc(429, 'Too many additions, of the user or of all users today (too_many_requests).')]
    #[ProblemDoc(503, 'Yugipedia cannot be read (source_unavailable).')]
    public function add(string $game, Request $request): JsonResponse
    {
        // Counted on every attempt, valid or not: per user, then for everyone.
        $userId = $this->currentUser->id();
        $this->yugipediaAddLimiter->create($userId)->consume()->ensureAccepted();
        $this->yugipediaAddGlobalLimiter->create('all')->consume()->ensureAccepted();

        $reference = mb_substr(RequestBody::fromRequest($request)->string('reference'), 0, 255);
        /** @var string $setId */
        $setId = $this->commands->dispatch(new AddOnDemandSet($game, $reference, $userId));
        /** @var list<SetSummary> $summaries */
        $summaries = $this->queries->ask(new GetSetSummaries([$setId]));

        return new JsonResponse(SetSummaryResponse::fromSummary($summaries[0]), JsonResponse::HTTP_CREATED);
    }
}
