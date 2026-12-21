<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http;

use App\Catalog\Application\Command\EnableSet;
use App\Catalog\Application\Command\ForceSetSync;
use App\Catalog\Application\Command\SyncSetList;
use App\Catalog\Application\Command\ValidateCardName;
use App\Catalog\Application\Query\AdminSetView;
use App\Catalog\Application\Query\ListAdminSets;
use App\Catalog\Application\Query\ListGames;
use App\Catalog\Domain\Exception\GameNotFound;
use App\Catalog\Domain\LocalizedNames;
use App\Catalog\Domain\NameCorrection;
use App\Shared\Application\AsyncCommandBus;
use App\Shared\Application\CommandBus;
use App\Shared\Application\QueryBus;
use App\Shared\Presentation\Http\Problem;
use App\Shared\Presentation\Http\ProblemDoc;
use App\Shared\Presentation\Http\RequestBody;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[OA\Tag(name: 'Administration')]
#[ProblemDoc(401, 'Not signed in (unauthenticated).')]
#[ProblemDoc(403, 'Administrators only (forbidden).')]
final readonly class AdminCatalogController
{
    public function __construct(
        private CommandBus $commands,
        private AsyncCommandBus $asyncCommands,
        private QueryBus $queries,
    ) {
    }

    #[Route('/api/admin/catalog/games/{game}/sync', name: 'api_admin_catalog_game_sync', methods: ['POST'])]
    #[OA\Post(summary: 'Queue the refresh of the list of sets of a game', description: 'The source is called by a worker, never by the request.')]
    #[OA\Parameter(name: 'game', in: 'path', required: true, schema: new OA\Schema(type: 'string', example: 'yugioh'))]
    #[OA\Response(response: 202, description: 'Refresh queued.')]
    #[ProblemDoc(404, 'Unknown game (not_found).')]
    public function syncGame(string $game): Response
    {
        // Rejected before queueing: an unknown game would only fail in the worker.
        /** @var list<array{code: string, name: string}> $games */
        $games = $this->queries->ask(new ListGames());
        if (!\in_array($game, array_column($games, 'code'), true)) {
            throw new GameNotFound();
        }
        $this->asyncCommands->dispatchAsync(new SyncSetList($game));

        return new Response(status: Response::HTTP_ACCEPTED);
    }

    #[Route('/api/admin/catalog/games/{game}/sets', name: 'api_admin_catalog_game_sets', methods: ['GET'])]
    #[OA\Get(summary: 'List the sets of a game for the administration', description: 'Without q: the sets followed by someone or enabled, newest release first. With q (2 characters or more): any set whose code or name contains it, whatever its status, at most 50.')]
    #[OA\Parameter(name: 'game', in: 'path', required: true, schema: new OA\Schema(type: 'string', example: 'yugioh'))]
    #[OA\Parameter(name: 'q', in: 'query', description: 'Set code or fragment of its name.', schema: new OA\Schema(type: 'string', minLength: 2))]
    #[OA\Response(response: 200, description: 'The sets.', content: new OA\JsonContent(type: 'array', items: new OA\Items(ref: new Model(type: AdminSetResponse::class))))]
    #[ProblemDoc(404, 'Unknown game (not_found).')]
    #[ProblemDoc(422, 'A query of a single character (invalid_query).')]
    public function listSets(string $game, Request $request): Response
    {
        $q = trim($request->query->getString('q'));
        if (1 === mb_strlen($q)) {
            return Problem::response(422, 'invalid_query', 'The query must have at least 2 characters.', [['field' => 'q', 'code' => 'invalid_query']]);
        }

        /** @var list<AdminSetView> $sets */
        $sets = $this->queries->ask(new ListAdminSets($game, $q));

        return new JsonResponse(array_map(AdminSetResponse::fromView(...), $sets));
    }

    #[Route('/api/admin/catalog/sets/{id}/sync', name: 'api_admin_catalog_set_sync', methods: ['POST'])]
    #[OA\Post(summary: 'Queue the synchronisation of a set, even a ready one')]
    #[OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))]
    #[OA\Response(response: 202, description: 'Synchronisation queued.')]
    #[ProblemDoc(404, 'Unknown set (not_found).')]
    public function syncSet(string $id): Response
    {
        $this->commands->dispatch(new ForceSetSync($id));

        return new Response(status: Response::HTTP_ACCEPTED);
    }

    #[Route('/api/admin/catalog/cards/{id}/names/{language}', name: 'api_admin_catalog_card_name', methods: ['PUT'])]
    #[OA\Put(summary: 'Correct the name of a card in a language', description: 'Direct correction: the name is kept across synchronisations.')]
    #[OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))]
    #[OA\Parameter(name: 'language', in: 'path', required: true, schema: new OA\Schema(type: 'string', enum: ['fr', 'en', 'de', 'it', 'es', 'pt']))]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(required: ['name'], properties: [new OA\Property(property: 'name', type: 'string', maxLength: 100)]))]
    #[OA\Response(response: 204, description: 'Name corrected.')]
    #[ProblemDoc(404, 'Unknown card (not_found).')]
    #[ProblemDoc(422, 'Invalid name (invalid_name) or unsupported language (invalid_language).')]
    public function correctName(string $id, string $language, Request $request): Response
    {
        $name = NameCorrection::cleanName(RequestBody::fromRequest($request)->string('name'));
        if (!LocalizedNames::supports($language)) {
            return Problem::response(422, 'invalid_language', 'The language is not supported.', [['field' => 'language', 'code' => 'invalid_language']]);
        }

        $this->commands->dispatch(new ValidateCardName($id, $language, $name));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/api/admin/catalog/sets/{id}/enabled', name: 'api_admin_catalog_set_enabled', methods: ['POST'])]
    #[OA\Post(summary: 'Enable or disable a set for everyone', description: 'Enabling a set whose content is not loaded queues its synchronisation.')]
    #[OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(required: ['enabled'], properties: [new OA\Property(property: 'enabled', type: 'boolean')]))]
    #[OA\Response(response: 204, description: 'Set updated.')]
    #[ProblemDoc(404, 'Unknown set (not_found).')]
    #[ProblemDoc(422, 'The enabled field must be a boolean (invalid_boolean).')]
    public function setEnabled(string $id, Request $request): Response
    {
        $enabled = RequestBody::fromRequest($request)->bool('enabled');
        if (null === $enabled) {
            return Problem::response(422, 'validation_failed', 'The request is invalid.', [['field' => 'enabled', 'code' => 'invalid_boolean']]);
        }

        $this->commands->dispatch(new EnableSet($id, $enabled));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
