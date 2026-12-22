<?php

declare(strict_types=1);

namespace App\Identity\Presentation\Http;

use App\Identity\Application\Command\ResendConfirmation;
use App\Identity\Domain\Email;
use App\Shared\Application\AsyncCommandBus;
use App\Shared\Presentation\Http\ProblemDoc;
use App\Shared\Presentation\Http\RequestBody;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

#[OA\Tag(name: 'Authentication')]
final readonly class ResendConfirmationController
{
    public function __construct(
        private AsyncCommandBus $commands,
        private RateLimiterFactoryInterface $passwordResetEmailLimiter,
        private RateLimiterFactoryInterface $passwordResetIpLimiter,
    ) {
    }

    #[Route('/api/auth/resend-confirmation', name: 'api_auth_resend_confirmation', methods: ['POST'])]
    #[OA\Post(summary: 'Send the confirmation e-mail again', description: 'Always answers 202 for a well-formed address, whether or not an account is waiting for confirmation.')]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(ref: new Model(type: EmailRequest::class)))]
    #[OA\Response(response: 202, description: 'Accepted.')]
    #[ProblemDoc(422, 'Malformed e-mail address (invalid_email).')]
    #[ProblemDoc(429, 'Too many requests for this address or from this IP.')]
    public function __invoke(Request $request): Response
    {
        // Normalizing first: a malformed address is rejected (422) before it consumes any limit.
        $email = Email::fromString(RequestBody::fromRequest($request)->string('email'))->toString();

        $this->passwordResetIpLimiter->create('confirm:'.$request->getClientIp())->consume()->ensureAccepted();
        $this->passwordResetEmailLimiter->create('confirm:'.$email)->consume()->ensureAccepted();

        // Queued, not handled here: the lookup, the writes and the e-mail run in a worker, so the answer
        // takes the same time whether or not an account is waiting for confirmation.
        $this->commands->dispatchAsync(new ResendConfirmation($email));

        return new Response(status: Response::HTTP_ACCEPTED);
    }
}
