<?php

declare(strict_types=1);

namespace App\Identity\Presentation\Http;

use App\Identity\Application\Command\SetAdminRole;
use App\Identity\Application\Command\SetBlocked;
use App\Identity\Application\Query\ListUsers;
use App\Identity\Application\Query\UserView;
use App\Identity\Infrastructure\Security\SecurityUser;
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
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[OA\Tag(name: 'Administration')]
#[ProblemDoc(401, 'Not signed in (unauthenticated).')]
#[ProblemDoc(403, 'Administrators only (forbidden).')]
final readonly class AdminUsersController
{
    private const UUID = '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}';

    private const MAX_PAGE = 10000;

    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    #[Route('/api/admin/users', name: 'api_admin_users', methods: ['GET'])]
    #[OA\Get(summary: 'List the accounts (20 per page), optionally filtered by a fragment of e-mail or display name')]
    #[OA\Parameter(name: 'q', in: 'query', description: 'Fragment of e-mail or display name.', schema: new OA\Schema(type: 'string'))]
    #[OA\Parameter(name: 'page', in: 'query', description: '1-based page number.', schema: new OA\Schema(type: 'integer', minimum: 1, default: 1))]
    #[OA\Response(response: 200, description: 'One page of accounts.', content: new OA\JsonContent(
        required: ['items', 'total', 'page', 'perPage'],
        properties: [
            new OA\Property(property: 'items', type: 'array', items: new OA\Items(ref: new Model(type: UserView::class))),
            new OA\Property(property: 'total', type: 'integer'),
            new OA\Property(property: 'page', type: 'integer'),
            new OA\Property(property: 'perPage', type: 'integer', example: 20),
        ],
    ))]
    public function list(Request $request): JsonResponse
    {
        // Anything but a positive integer reads as the first page (getInt() would reject the request).
        $page = $request->query->getString('page', '1');

        return new JsonResponse($this->queries->ask(new ListUsers(
            $request->query->getString('q'),
            // Bounded: a huge offset would overflow the integer arithmetic of the pagination.
            ctype_digit($page) ? min(self::MAX_PAGE, max(1, (int) $page)) : 1,
        )));
    }

    #[Route('/api/admin/users/{id}/admin', name: 'api_admin_users_admin', methods: ['POST'], requirements: ['id' => self::UUID])]
    #[OA\Post(summary: 'Grant or revoke the administrator role')]
    #[OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(required: ['admin'], properties: [new OA\Property(property: 'admin', type: 'boolean')]))]
    #[OA\Response(response: 204, description: 'Role updated.')]
    #[ProblemDoc(404, 'Unknown account (not_found).')]
    #[ProblemDoc(409, 'At least one active administrator must remain (last_admin), or the account to promote is pending or blocked (account_not_active).')]
    #[ProblemDoc(422, 'The admin field must be a boolean (invalid_boolean).')]
    public function setAdmin(string $id, Request $request): Response
    {
        $admin = RequestBody::fromRequest($request)->bool('admin');
        if (null === $admin) {
            return Problem::response(422, 'validation_failed', 'The request is invalid.', [['field' => 'admin', 'code' => 'invalid_boolean']]);
        }

        $this->commands->dispatch(new SetAdminRole($id, $admin));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/api/admin/users/{id}/blocked', name: 'api_admin_users_blocked', methods: ['POST'], requirements: ['id' => self::UUID])]
    #[OA\Post(summary: 'Block or unblock an account', description: 'A blocked account loses its sessions and cannot sign in.')]
    #[OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(required: ['blocked'], properties: [new OA\Property(property: 'blocked', type: 'boolean')]))]
    #[OA\Response(response: 204, description: 'Status updated.')]
    #[ProblemDoc(404, 'Unknown account (not_found).')]
    #[ProblemDoc(409, 'An administrator cannot block themselves (cannot_block_self) nor the last active administrator (last_admin).')]
    #[ProblemDoc(422, 'The blocked field must be a boolean (invalid_boolean).')]
    public function setBlocked(string $id, Request $request, #[CurrentUser] SecurityUser $actor): Response
    {
        $blocked = RequestBody::fromRequest($request)->bool('blocked');
        if (null === $blocked) {
            return Problem::response(422, 'validation_failed', 'The request is invalid.', [['field' => 'blocked', 'code' => 'invalid_boolean']]);
        }

        $this->commands->dispatch(new SetBlocked($actor->id(), $id, $blocked));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
