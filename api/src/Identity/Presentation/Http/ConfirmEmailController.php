<?php

declare(strict_types=1);

namespace App\Identity\Presentation\Http;

use App\Identity\Application\Command\ConfirmEmail;
use App\Shared\Application\CommandBus;
use App\Shared\Presentation\Http\ProblemDoc;
use App\Shared\Presentation\Http\RequestBody;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[OA\Tag(name: 'Authentication')]
final readonly class ConfirmEmailController
{
    public function __construct(private CommandBus $commands)
    {
    }

    #[Route('/api/auth/confirm-email', name: 'api_auth_confirm_email', methods: ['POST'])]
    #[OA\Post(summary: 'Confirm an e-mail address with the token received by e-mail')]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(ref: new Model(type: ConfirmEmailRequest::class)))]
    #[OA\Response(response: 204, description: 'E-mail confirmed.')]
    #[ProblemDoc(400, 'Invalid, expired or already used token (invalid_token).')]
    #[ProblemDoc(403, 'The account is blocked (account_blocked).')]
    public function __invoke(Request $request): Response
    {
        $this->commands->dispatch(new ConfirmEmail(RequestBody::fromRequest($request)->string('token')));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
