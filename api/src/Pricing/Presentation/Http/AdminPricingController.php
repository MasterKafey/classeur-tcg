<?php

declare(strict_types=1);

namespace App\Pricing\Presentation\Http;

use App\Pricing\Application\Command\LinkSetToExpansion;
use App\Pricing\Application\Command\MapPrintingManually;
use App\Pricing\Application\Command\RefreshPrices;
use App\Pricing\Application\Command\UnlinkSetExpansion;
use App\Pricing\Application\Command\UnmapPrinting;
use App\Pricing\Application\Port\PricingModules;
use App\Pricing\Application\Query\EditionLinkView;
use App\Pricing\Application\Query\ExpansionCandidate;
use App\Pricing\Application\Query\GetSetPricingAdmin;
use App\Pricing\Application\Query\ListExpansionProducts;
use App\Pricing\Application\Query\PrintingMappingView;
use App\Pricing\Application\Query\SetPricingAdmin;
use App\Pricing\Domain\PriceVariant;
use App\Pricing\Domain\SetMarketLink;
use App\Shared\Application\AsyncCommandBus;
use App\Shared\Application\CommandBus;
use App\Shared\Application\QueryBus;
use App\Shared\Domain\Uuid;
use App\Shared\Presentation\Http\Problem;
use App\Shared\Presentation\Http\ProblemDoc;
use App\Shared\Presentation\Http\RequestBody;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[OA\Tag(name: 'Administration')]
#[ProblemDoc(401, 'Not signed in (unauthenticated).')]
#[ProblemDoc(403, 'Administrators only (forbidden).')]
final readonly class AdminPricingController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
        private AsyncCommandBus $asyncCommands,
        private PricingModules $modules,
    ) {
    }

    #[Route('/api/admin/pricing/games/{game}/refresh', name: 'api_admin_pricing_game_refresh', methods: ['POST'])]
    #[OA\Post(summary: 'Queue the refresh of the Cardmarket prices of a game', description: 'Cardmarket is called by a worker, never by the request; each file is downloaded at most once every 20 hours.')]
    #[OA\Parameter(name: 'game', in: 'path', required: true, schema: new OA\Schema(type: 'string', example: 'yugioh'))]
    #[OA\Response(response: 202, description: 'Refresh queued.')]
    #[ProblemDoc(404, 'Game without prices (not_found).')]
    public function refresh(string $game): Response
    {
        // Rejected before queueing: a game without pricing module would only be ignored by the worker.
        if (null === $this->modules->find($game)) {
            return Problem::response(404, 'not_found', 'Not found.');
        }
        $this->asyncCommands->dispatchAsync(new RefreshPrices($game));

        return new Response(status: Response::HTTP_ACCEPTED);
    }

    #[Route('/api/admin/pricing/printings/{id}/mapping', name: 'api_admin_pricing_mapping_put', methods: ['PUT'])]
    #[OA\Put(summary: 'Map a printing to a Cardmarket product by hand', description: 'Creates or replaces the manual mapping of the printing; no computation touches it any more.')]
    #[OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(required: ['productId', 'variant'], properties: [
        new OA\Property(property: 'productId', type: 'integer', minimum: 1, example: 712345),
        new OA\Property(property: 'variant', type: 'string', enum: ['normal', 'foil']),
    ]))]
    #[OA\Response(response: 204, description: 'Mapping recorded.')]
    #[ProblemDoc(404, 'Unknown printing (printing_not_found), or product absent from the Cardmarket list of its game (market_product_not_found).')]
    #[ProblemDoc(422, 'productId must be a positive integer (invalid_product_id), variant normal or foil (invalid_variant).')]
    public function map(string $id, Request $request): Response
    {
        $body = RequestBody::fromRequest($request);
        $productId = $body->int('productId');
        if (null === $productId || $productId <= 0) {
            return Problem::violation('productId', 'invalid_product_id');
        }
        $variant = PriceVariant::tryFrom($body->string('variant'));
        if (null === $variant) {
            return Problem::violation('variant', 'invalid_variant');
        }

        $this->commands->dispatch(new MapPrintingManually($id, $productId, $variant->value));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/api/admin/pricing/printings/{id}/mapping', name: 'api_admin_pricing_mapping_delete', methods: ['DELETE'])]
    #[OA\Delete(summary: 'Remove the manual mapping of a printing', description: 'Idempotent. The next refresh computes the mapping again.')]
    #[OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))]
    #[OA\Response(response: 204, description: 'Manual mapping removed (or there was none).')]
    public function unmap(string $id): Response
    {
        $this->commands->dispatch(new UnmapPrinting($id));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/api/admin/pricing/sets/{setId}/expansion', name: 'api_admin_pricing_set_expansion', methods: ['PUT'])]
    #[OA\Put(summary: 'Choose the Cardmarket expansion of a set by hand', description: 'The link becomes manual: no computation replaces it. Without edition it is the link of the main group; with one, the link of that separate edition only.')]
    #[OA\Parameter(name: 'setId', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(required: ['expansionId'], properties: [
        new OA\Property(property: 'expansionId', type: 'integer', minimum: 1, maximum: SetMarketLink::MAX_EXPANSION_ID, example: 5123),
        new OA\Property(property: 'edition', type: 'string', description: 'A separate edition declared by the pricing module of the game (a finish code).', example: 'beta'),
    ]))]
    #[OA\Response(response: 204, description: 'Link recorded.')]
    #[ProblemDoc(404, 'Unknown set (not_found).')]
    #[ProblemDoc(422, 'expansionId must be a positive 32-bit integer (invalid_expansion_id), or the edition is not declared for the game (unknown_edition).')]
    public function linkExpansion(string $setId, Request $request): Response
    {
        $body = RequestBody::fromRequest($request);
        $expansionId = $body->int('expansionId');
        if (null === $expansionId || $expansionId <= 0 || $expansionId > SetMarketLink::MAX_EXPANSION_ID) {
            return Problem::violation('expansionId', 'invalid_expansion_id');
        }

        $this->commands->dispatch(new LinkSetToExpansion($setId, $expansionId, $body->optionalString('edition')));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/api/admin/pricing/sets/{setId}/expansion', name: 'api_admin_pricing_set_expansion_delete', methods: ['DELETE'])]
    #[OA\Delete(summary: 'Give the Cardmarket expansion of a set back to the computation', description: 'A manual link is removed; a computed (heuristic) link stays. In both cases the prices of the set are queued for a new computation. Without edition it is the link of the main group; with one, the link of that separate edition only.')]
    #[OA\Parameter(name: 'setId', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))]
    #[OA\Parameter(name: 'edition', in: 'query', required: false, description: 'A separate edition declared by the pricing module of the game (a finish code).', schema: new OA\Schema(type: 'string', example: 'beta'))]
    #[OA\Response(response: 204, description: 'Done; the refresh of the set is queued.')]
    #[ProblemDoc(404, 'Unknown set (not_found).')]
    #[ProblemDoc(422, 'The edition is not declared for the game (unknown_edition).')]
    public function unlinkExpansion(string $setId, Request $request): Response
    {
        if (!Uuid::isValid($setId)) {
            return Problem::response(404, 'not_found', 'Not found.');
        }
        // A repeated or array parameter reads as the empty string, which no game declares.
        $edition = $request->query->all()['edition'] ?? null;

        $this->commands->dispatch(new UnlinkSetExpansion($setId, null === $edition ? null : (\is_string($edition) ? $edition : '')));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/api/admin/pricing/sets/{setId}', name: 'api_admin_pricing_set', methods: ['GET'])]
    #[OA\Get(summary: 'The Cardmarket link, the candidate expansions and the mappings of a set', description: 'Candidates are the 5 expansions sharing the most card names with the set, best first. Link and candidates are those of the main group (the versions outside the separate editions of the game); each separate edition with versions in the set has its own link and candidates in editions. Printings are by card number then rarity order.')]
    #[OA\Parameter(name: 'setId', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))]
    #[OA\Response(response: 200, description: 'The pricing of the set.', content: new OA\JsonContent(
        required: ['link', 'candidates', 'printings', 'editions'],
        properties: [
            new OA\Property(property: 'link', nullable: true, required: ['expansionId', 'origin'], properties: [
                new OA\Property(property: 'expansionId', type: 'integer'),
                new OA\Property(property: 'origin', type: 'string', enum: ['heuristic', 'manual']),
            ], type: 'object'),
            new OA\Property(property: 'candidates', type: 'array', items: new OA\Items(required: ['expansionId', 'matchedNames', 'productCount', 'sampleNames'], properties: [
                new OA\Property(property: 'expansionId', type: 'integer'),
                new OA\Property(property: 'matchedNames', type: 'integer'),
                new OA\Property(property: 'productCount', type: 'integer'),
                new OA\Property(property: 'sampleNames', type: 'array', items: new OA\Items(type: 'string'), maxItems: 3),
            ], type: 'object')),
            new OA\Property(property: 'editions', description: 'One entry per separate edition of the game with versions in the set, in the declared order; empty for a game without separate edition.', type: 'array', items: new OA\Items(required: ['edition', 'expansionId', 'origin', 'candidates'], properties: [
                new OA\Property(property: 'edition', type: 'string', example: 'beta'),
                new OA\Property(property: 'expansionId', type: 'integer', nullable: true, description: 'Null when the edition has no link.'),
                new OA\Property(property: 'origin', type: 'string', enum: ['heuristic', 'manual'], nullable: true),
                new OA\Property(property: 'candidates', type: 'array', items: new OA\Items(required: ['expansionId', 'matchedNames', 'productCount', 'sampleNames'], properties: [
                    new OA\Property(property: 'expansionId', type: 'integer'),
                    new OA\Property(property: 'matchedNames', type: 'integer'),
                    new OA\Property(property: 'productCount', type: 'integer'),
                    new OA\Property(property: 'sampleNames', type: 'array', items: new OA\Items(type: 'string'), maxItems: 3),
                ], type: 'object')),
            ], type: 'object')),
            new OA\Property(property: 'printings', type: 'array', items: new OA\Items(required: ['printingId', 'cardNumber', 'englishName', 'rarityCode', 'finish', 'mapping'], properties: [
                new OA\Property(property: 'printingId', type: 'string', format: 'uuid'),
                new OA\Property(property: 'cardNumber', type: 'string'),
                new OA\Property(property: 'englishName', type: 'string', nullable: true, description: 'Null when the card has no English name.'),
                new OA\Property(property: 'rarityCode', type: 'string'),
                new OA\Property(property: 'finish', type: 'string', enum: ['normal', 'foil', 'etched', 'holo', 'reverse', 'pokeball', 'masterball', 'cosmos', 'beta']),
                new OA\Property(property: 'mapping', nullable: true, required: ['productId', 'productName', 'variant', 'origin'], properties: [
                    new OA\Property(property: 'productId', type: 'integer'),
                    new OA\Property(property: 'productName', type: 'string', nullable: true, description: 'Null when the product left the Cardmarket list.'),
                    new OA\Property(property: 'variant', type: 'string', enum: ['normal', 'foil']),
                    new OA\Property(property: 'origin', type: 'string', enum: ['exact', 'heuristic', 'manual']),
                ], type: 'object'),
            ], type: 'object')),
        ],
        type: 'object',
    ))]
    #[ProblemDoc(404, 'Unknown set (not_found).')]
    public function setPricing(string $setId): JsonResponse
    {
        if (!Uuid::isValid($setId)) {
            return Problem::response(404, 'not_found', 'Not found.');
        }

        /** @var SetPricingAdmin $admin */
        $admin = $this->queries->ask(new GetSetPricingAdmin($setId));

        return new JsonResponse([
            'link' => null === $admin->expansionId ? null : ['expansionId' => $admin->expansionId, 'origin' => $admin->origin],
            'candidates' => self::candidates($admin->candidates),
            'printings' => array_map(static fn (PrintingMappingView $printing): array => [
                'printingId' => $printing->printingId,
                'cardNumber' => $printing->cardNumber,
                'englishName' => $printing->englishName,
                'rarityCode' => $printing->rarityCode,
                'finish' => $printing->finish,
                'mapping' => null === $printing->productId ? null : [
                    'productId' => $printing->productId,
                    'productName' => $printing->productName,
                    'variant' => $printing->variant,
                    'origin' => $printing->origin,
                ],
            ], $admin->printings),
            'editions' => array_map(static fn (EditionLinkView $edition): array => [
                'edition' => $edition->edition,
                'expansionId' => $edition->expansionId,
                'origin' => $edition->origin,
                'candidates' => self::candidates($edition->candidates),
            ], $admin->editions),
        ]);
    }

    #[Route('/api/admin/pricing/games/{game}/expansions/{expansionId}/products', name: 'api_admin_pricing_expansion_products', requirements: ['expansionId' => '\d+'], methods: ['GET'])]
    #[OA\Get(summary: 'The Cardmarket products of an expansion', description: 'By product identifier; an expansion without product gives an empty list.')]
    #[OA\Parameter(name: 'game', in: 'path', required: true, schema: new OA\Schema(type: 'string', example: 'yugioh'))]
    #[OA\Parameter(name: 'expansionId', in: 'path', required: true, schema: new OA\Schema(type: 'integer', example: 5123))]
    #[OA\Response(response: 200, description: 'The products.', content: new OA\JsonContent(type: 'array', items: new OA\Items(required: ['productId', 'name'], properties: [
        new OA\Property(property: 'productId', type: 'integer'),
        new OA\Property(property: 'name', type: 'string'),
    ], type: 'object')))]
    #[ProblemDoc(404, 'Game without prices (not_found).')]
    public function expansionProducts(string $game, int $expansionId): Response
    {
        if (null === $this->modules->find($game)) {
            return Problem::response(404, 'not_found', 'Not found.');
        }

        return new JsonResponse($this->queries->ask(new ListExpansionProducts($game, $expansionId)));
    }

    /**
     * @param list<ExpansionCandidate> $candidates
     *
     * @return list<array{expansionId: int, matchedNames: int, productCount: int, sampleNames: list<string>}>
     */
    private static function candidates(array $candidates): array
    {
        return array_map(static fn (ExpansionCandidate $candidate): array => [
            'expansionId' => $candidate->expansionId,
            'matchedNames' => $candidate->matchedNames,
            'productCount' => $candidate->productCount,
            'sampleNames' => $candidate->sampleNames,
        ], $candidates);
    }
}
