<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http;

use App\Catalog\Application\Command\ProposeNameCorrection;
use App\Catalog\Application\Query\ListMyNameCorrections;
use App\Catalog\Application\Query\NameCorrectionView;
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

#[OA\Tag(name: 'Catalog')]
#[ProblemDoc(401, 'Not signed in (unauthenticated).')]
final readonly class NameCorrectionsController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
        private CurrentUser $currentUser,
        private RateLimiterFactoryInterface $nameCorrectionLimiter,
    ) {
    }

    #[Route('/api/catalog/cards/{id}/name-corrections', name: 'api_catalog_card_name_correction', methods: ['POST'])]
    #[OA\Post(summary: 'Propose the name of a card in a language', description: 'Nothing changes in the catalogue until an administrator accepts the proposal. 20 attempts per hour.')]
    #[OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(required: ['language', 'name'], properties: [
        new OA\Property(property: 'language', type: 'string', enum: ['fr', 'en', 'de', 'it', 'es', 'pt']),
        new OA\Property(property: 'name', type: 'string', maxLength: 100),
    ]))]
    #[OA\Response(response: 201, description: 'Proposal recorded.', content: new OA\JsonContent(required: ['id'], properties: [new OA\Property(property: 'id', type: 'string', format: 'uuid')]))]
    #[ProblemDoc(404, 'Unknown card (not_found).')]
    #[ProblemDoc(409, 'The user already has a pending proposal for this card and language (correction_pending).')]
    #[ProblemDoc(422, 'Invalid name (invalid_name), unsupported language (invalid_language) or the card already has this name (same_name).')]
    #[ProblemDoc(429, 'Too many attempts (too_many_requests).')]
    public function propose(string $id, Request $request): JsonResponse
    {
        // Counted on every attempt, valid or not.
        $this->nameCorrectionLimiter->create($this->currentUser->id())->consume()->ensureAccepted();

        $body = RequestBody::fromRequest($request);
        /** @var string $correctionId */
        $correctionId = $this->commands->dispatch(new ProposeNameCorrection(
            $this->currentUser->id(),
            $id,
            $body->string('language'),
            $body->string('name'),
        ));

        return new JsonResponse(['id' => $correctionId], JsonResponse::HTTP_CREATED);
    }

    #[Route('/api/me/name-corrections', name: 'api_me_name_corrections', methods: ['GET'])]
    #[OA\Get(summary: 'The name proposals of the user', description: 'Most recent first.')]
    #[OA\Response(response: 200, description: 'The proposals.', content: new OA\JsonContent(type: 'array', items: new OA\Items(ref: new Model(type: NameCorrectionResponse::class))))]
    public function mine(): JsonResponse
    {
        /** @var list<NameCorrectionView> $views */
        $views = $this->queries->ask(new ListMyNameCorrections($this->currentUser->id()));

        return new JsonResponse(array_map(NameCorrectionResponse::fromView(...), $views));
    }
}
