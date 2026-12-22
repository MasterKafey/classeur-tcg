<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http;

use App\Catalog\Application\Command\AcceptNameCorrection;
use App\Catalog\Application\Command\RejectNameCorrection;
use App\Catalog\Application\Query\ListNameCorrections;
use App\Catalog\Application\Query\NameCorrectionView;
use App\Shared\Application\CommandBus;
use App\Shared\Application\CurrentUser;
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
final readonly class AdminNameCorrectionsController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
        private CurrentUser $currentUser,
    ) {
    }

    #[Route('/api/admin/catalog/name-corrections', name: 'api_admin_name_corrections', methods: ['GET'])]
    #[OA\Get(summary: 'The name proposals of every user', description: 'Most recent first, 20 per page. Only the pending ones unless a status is given.')]
    #[OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['pending', 'accepted', 'rejected', 'all'], default: 'pending'))]
    #[OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, default: 1))]
    #[OA\Response(response: 200, description: 'A page of proposals.', content: new OA\JsonContent(
        required: ['items', 'total', 'page', 'perPage'],
        properties: [
            new OA\Property(property: 'items', type: 'array', items: new OA\Items(ref: new Model(type: NameCorrectionResponse::class))),
            new OA\Property(property: 'total', type: 'integer'),
            new OA\Property(property: 'page', type: 'integer'),
            new OA\Property(property: 'perPage', type: 'integer'),
        ],
    ))]
    #[ProblemDoc(422, 'Unknown status (invalid_status) or page that is not a positive integer (invalid_page).')]
    public function list(Request $request): Response
    {
        $status = $request->query->has('status') ? (string) $request->query->get('status') : 'pending';
        if (!\in_array($status, ['pending', 'accepted', 'rejected', 'all'], true)) {
            return Problem::response(422, 'invalid_status', 'The status is not supported.', [['field' => 'status', 'code' => 'invalid_status']]);
        }
        $page = $request->query->has('page') ? (string) $request->query->get('page') : '1';
        if (1 !== preg_match('/^[1-9][0-9]{0,8}$/', $page)) {
            return Problem::response(422, 'invalid_page', 'The page is invalid.', [['field' => 'page', 'code' => 'invalid_page']]);
        }

        /** @var positive-int $number validated above */
        $number = (int) $page;
        /** @var array{items: list<NameCorrectionView>, total: int, page: int, perPage: int} $result */
        $result = $this->queries->ask(new ListNameCorrections('all' === $status ? null : $status, $number));

        return new JsonResponse([
            'items' => array_map(NameCorrectionResponse::fromView(...), $result['items']),
            'total' => $result['total'],
            'page' => $result['page'],
            'perPage' => $result['perPage'],
        ]);
    }

    #[Route('/api/admin/catalog/name-corrections/{id}/accept', name: 'api_admin_name_correction_accept', methods: ['POST'])]
    #[OA\Post(summary: 'Accept a proposal', description: 'The card takes the proposed name, or the name given when the administrator adjusts it.')]
    #[OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))]
    #[OA\RequestBody(required: false, content: new OA\JsonContent(properties: [new OA\Property(property: 'name', type: 'string', maxLength: 100)]))]
    #[OA\Response(response: 204, description: 'Proposal accepted.')]
    #[ProblemDoc(404, 'Unknown proposal (not_found).')]
    #[ProblemDoc(409, 'The proposal is already decided (correction_decided).')]
    #[ProblemDoc(422, 'Invalid name (invalid_name).')]
    public function accept(string $id, Request $request): Response
    {
        $name = RequestBody::fromRequest($request)->optionalString('name');
        $this->commands->dispatch(new AcceptNameCorrection($id, $this->currentUser->id(), $name));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/api/admin/catalog/name-corrections/{id}/reject', name: 'api_admin_name_correction_reject', methods: ['POST'])]
    #[OA\Post(summary: 'Reject a proposal', description: 'The catalogue is not changed.')]
    #[OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))]
    #[OA\Response(response: 204, description: 'Proposal rejected.')]
    #[ProblemDoc(404, 'Unknown proposal (not_found).')]
    #[ProblemDoc(409, 'The proposal is already decided (correction_decided).')]
    public function reject(string $id): Response
    {
        $this->commands->dispatch(new RejectNameCorrection($id, $this->currentUser->id()));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
