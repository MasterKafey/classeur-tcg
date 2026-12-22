<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http;

use App\Catalog\Application\Query\ParseQuickEntry;
use App\Catalog\Application\Query\QuickEntryResult;
use App\Shared\Application\CurrentUser;
use App\Shared\Application\QueryBus;
use App\Shared\Presentation\Http\Problem;
use App\Shared\Presentation\Http\ProblemDoc;
use App\Shared\Presentation\Http\RequestBody;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

#[OA\Tag(name: 'Catalogue')]
#[ProblemDoc(401, 'Not signed in (unauthenticated).')]
final readonly class QuickEntryController
{
    public function __construct(
        private QueryBus $queries,
        private CurrentUser $currentUser,
        private RateLimiterFactoryInterface $quickEntryPreviewLimiter,
    ) {
    }

    #[Route('/api/catalog/sets/{id}/quick-entry', name: 'api_catalog_set_quick_entry', methods: ['POST'])]
    #[OA\Post(
        summary: 'Read a quick-entry text against the cards of a set',
        description: 'Reading only, nothing is recorded. 120 previews per minute and per user. Lines come in text order and are not merged; each piece that cannot be read is listed in rejected with its reason.',
    )]
    #[OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(required: ['text'], properties: [new OA\Property(property: 'text', type: 'string', example: '034*2+1sr+003 extend art')]))]
    #[OA\Response(response: 200, description: 'What the text says.', content: new OA\JsonContent(ref: new Model(type: QuickEntryResponse::class)))]
    #[ProblemDoc(404, 'Unknown set (not_found).')]
    #[ProblemDoc(422, 'More than 4000 characters or 200 pieces (quick_entry_too_long); a text that is not a string (violation on text: invalid_text).')]
    #[ProblemDoc(429, 'Too many previews (too_many_requests).')]
    public function parse(string $id, Request $request): JsonResponse
    {
        // Counted on every attempt, valid or not.
        $this->quickEntryPreviewLimiter->create($this->currentUser->id())->consume()->ensureAccepted();

        $body = RequestBody::fromRequest($request);
        if (!$body->hasString('text')) {
            return Problem::violation('text', 'invalid_text');
        }

        /** @var QuickEntryResult $result */
        $result = $this->queries->ask(new ParseQuickEntry($id, $body->string('text')));

        return new JsonResponse(QuickEntryResponse::fromResult($result));
    }
}
