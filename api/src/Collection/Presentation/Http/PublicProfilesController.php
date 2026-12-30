<?php

declare(strict_types=1);

namespace App\Collection\Presentation\Http;

use App\Collection\Application\Query\GetPublicProfile;
use App\Collection\Application\Query\GetPublicSet;
use App\Collection\Application\Query\GetPublicSetPrices;
use App\Collection\Application\Query\PublicProfileSetsView;
use App\Collection\Application\Query\PublicSetView;
use App\Pricing\Application\Query\PriceView;
use App\Pricing\Application\Query\SetPrices;
use App\Shared\Application\CurrentUser;
use App\Shared\Application\QueryBus;
use App\Shared\Presentation\Http\ProblemDoc;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Read-only views of a public profile, open without a session (see access_control). A private profile, an
 * unknown handle, a pending or blocked account and an unfollowed set all answer the very same 404.
 */
#[OA\Tag(name: 'Public profiles')]
#[ProblemDoc(404, 'No public profile, or no such set on it (not_found): the reason is never told.')]
#[ProblemDoc(429, 'Too many requests from this address (too_many_requests).')]
final readonly class PublicProfilesController
{
    public function __construct(
        private QueryBus $queries,
        private CurrentUser $currentUser,
        private RateLimiterFactoryInterface $publicProfileLimiter,
    ) {
    }

    #[Route('/api/profiles/{handle}', name: 'api_public_profile', methods: ['GET'])]
    #[OA\Get(summary: 'A public profile and the sets its owner follows', description: 'Open without a session; the signed-in owner also sees their private profile. 120 requests per minute per IP address.', security: [])]
    #[OA\Parameter(name: 'handle', in: 'path', required: true, schema: new OA\Schema(type: 'string', example: 'etoily'))]
    #[OA\Response(response: 200, description: 'The profile.', content: new OA\JsonContent(ref: new Model(type: PublicProfileResponse::class)))]
    public function profile(string $handle, Request $request): JsonResponse
    {
        $this->consume($request);

        /** @var PublicProfileSetsView $view */
        $view = $this->queries->ask(new GetPublicProfile($handle, $this->currentUser->idIfAuthenticated()));

        return new JsonResponse(PublicProfileResponse::fromView($view));
    }

    #[Route('/api/profiles/{handle}/sets/{setId}', name: 'api_public_profile_set', methods: ['GET'])]
    #[OA\Get(summary: 'A set of a public profile, with what its owner holds', description: 'Only a ready set the owner follows. Open without a session; 120 requests per minute per IP address, shared with the profile.', security: [])]
    #[OA\Parameter(name: 'handle', in: 'path', required: true, schema: new OA\Schema(type: 'string', example: 'etoily'))]
    #[OA\Parameter(name: 'setId', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))]
    #[OA\Response(response: 200, description: 'The set and the holdings.', content: new OA\JsonContent(ref: new Model(type: PublicSetResponse::class)))]
    public function set(string $handle, string $setId, Request $request): JsonResponse
    {
        $this->consume($request);

        /** @var PublicSetView $view */
        $view = $this->queries->ask(new GetPublicSet($handle, $setId, $this->currentUser->idIfAuthenticated()));

        return new JsonResponse(PublicSetResponse::fromView($view));
    }

    #[Route('/api/profiles/{handle}/sets/{setId}/prices', name: 'api_public_profile_set_prices', methods: ['GET'])]
    #[OA\Get(summary: 'The latest Cardmarket price of each printing of a set of a public profile', description: 'The same prices the owner sees (GET /api/pricing/sets/{setId}/prices), printing by printing: never a total, a value nor a history. Only a ready set the owner follows. Open without a session; 120 requests per minute per IP address, shared with the profile.', security: [])]
    #[OA\Parameter(name: 'handle', in: 'path', required: true, schema: new OA\Schema(type: 'string', example: 'etoily'))]
    #[OA\Parameter(name: 'setId', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))]
    #[OA\Response(response: 200, description: 'The prices, keyed by printing id.', content: new OA\JsonContent(
        required: ['priceDate', 'prices'],
        properties: [
            new OA\Property(property: 'priceDate', type: 'string', format: 'date', nullable: true, description: 'The most recent price date.'),
            // The schema is Pricing's; its PHP class belongs to Pricing's Presentation layer, which Collection may not use.
            new OA\Property(property: 'prices', type: 'object', additionalProperties: new OA\AdditionalProperties(ref: '#/components/schemas/PriceView')),
        ],
        type: 'object',
    ))]
    public function prices(string $handle, string $setId, Request $request): JsonResponse
    {
        $this->consume($request);

        /** @var SetPrices $prices */
        $prices = $this->queries->ask(new GetPublicSetPrices($handle, $setId, $this->currentUser->idIfAuthenticated()));

        // An ArrayObject keeps an empty map an object ({}) instead of a list ([]).
        return new JsonResponse([
            'priceDate' => $prices->priceDate,
            'prices' => new \ArrayObject(array_map(static fn (PriceView $view): array => [
                'date' => $view->date,
                'avg' => $view->avg,
                'low' => $view->low,
                'trend' => $view->trend,
                'avg1' => $view->avg1,
                'avg7' => $view->avg7,
                'avg30' => $view->avg30,
                'reference' => $view->reference,
            ], $prices->prices)),
        ]);
    }

    /**
     * Counted on every request, found or not, so that handles cannot be enumerated quickly.
     */
    private function consume(Request $request): void
    {
        $this->publicProfileLimiter->create($request->getClientIp())->consume()->ensureAccepted();
    }
}
