<?php

declare(strict_types=1);

namespace App\Pricing\Presentation\Http;

use App\Pricing\Application\Command\LinkSetToExpansion;
use App\Pricing\Application\Command\MapPrintingManually;
use App\Pricing\Application\Command\RefreshPrices;
use App\Pricing\Application\Command\UnmapPrinting;
use App\Pricing\Application\Port\PricingModules;
use App\Pricing\Domain\PriceVariant;
use App\Shared\Application\AsyncCommandBus;
use App\Shared\Application\CommandBus;
use App\Shared\Presentation\Http\Problem;
use App\Shared\Presentation\Http\ProblemDoc;
use App\Shared\Presentation\Http\RequestBody;
use OpenApi\Attributes as OA;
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
    #[OA\Put(summary: 'Choose the Cardmarket expansion of a set by hand', description: 'The link becomes manual: no computation replaces it.')]
    #[OA\Parameter(name: 'setId', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(required: ['expansionId'], properties: [
        new OA\Property(property: 'expansionId', type: 'integer', minimum: 1, example: 5123),
    ]))]
    #[OA\Response(response: 204, description: 'Link recorded.')]
    #[ProblemDoc(404, 'Unknown set (not_found).')]
    #[ProblemDoc(422, 'expansionId must be a positive integer (invalid_expansion_id).')]
    public function linkExpansion(string $setId, Request $request): Response
    {
        $expansionId = RequestBody::fromRequest($request)->int('expansionId');
        if (null === $expansionId || $expansionId <= 0) {
            return Problem::violation('expansionId', 'invalid_expansion_id');
        }

        $this->commands->dispatch(new LinkSetToExpansion($setId, $expansionId));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
