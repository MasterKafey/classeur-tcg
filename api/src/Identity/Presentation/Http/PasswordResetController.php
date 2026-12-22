<?php

declare(strict_types=1);

namespace App\Identity\Presentation\Http;

use App\Identity\Application\Command\RequestPasswordReset;
use App\Identity\Application\Command\ResetPassword;
use App\Identity\Domain\Email;
use App\Shared\Application\AsyncCommandBus;
use App\Shared\Application\CommandBus;
use App\Shared\Presentation\Http\ProblemDoc;
use App\Shared\Presentation\Http\RequestBody;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

#[OA\Tag(name: 'Authentication')]
final readonly class PasswordResetController
{
    public function __construct(
        private CommandBus $commands,
        private AsyncCommandBus $asyncCommands,
        private RateLimiterFactoryInterface $passwordResetEmailLimiter,
        private RateLimiterFactoryInterface $passwordResetIpLimiter,
    ) {
    }

    #[Route('/api/auth/password-reset/request', name: 'api_auth_password_reset_request', methods: ['POST'])]
    #[OA\Post(summary: 'Ask for a password reset e-mail', description: 'Always answers 202 for a well-formed address, whether or not an account can be reset.')]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(ref: new Model(type: EmailRequest::class)))]
    #[OA\Response(response: 202, description: 'Accepted.')]
    #[ProblemDoc(422, 'Malformed e-mail address (invalid_email).')]
    #[ProblemDoc(429, 'Too many requests for this address or from this IP.')]
    public function request(Request $request): Response
    {
        // Normalizing first: a malformed address is rejected (422) before it consumes any limit.
        $email = Email::fromString(RequestBody::fromRequest($request)->string('email'))->toString();

        $this->passwordResetIpLimiter->create('reset:'.$request->getClientIp())->consume()->ensureAccepted();
        $this->passwordResetEmailLimiter->create('reset:'.$email)->consume()->ensureAccepted();

        // Queued, not handled here: the lookup, the writes and the e-mail run in a worker, so the answer
        // takes the same time whether or not an account exists.
        $this->asyncCommands->dispatchAsync(new RequestPasswordReset($email));

        return new Response(status: Response::HTTP_ACCEPTED);
    }

    #[Route('/api/auth/password-reset/confirm', name: 'api_auth_password_reset_confirm', methods: ['POST'])]
    #[OA\Post(summary: 'Choose a new password with the token received by e-mail', description: 'Also confirms a pending e-mail address and ends the other sessions of the account.')]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(ref: new Model(type: ResetPasswordRequest::class)))]
    #[OA\Response(response: 204, description: 'Password changed.')]
    #[ProblemDoc(400, 'Invalid, expired or already used token (invalid_token).')]
    #[ProblemDoc(422, 'Password too short or too long (invalid_password).')]
    public function confirm(Request $request): Response
    {
        $body = RequestBody::fromRequest($request);
        $this->commands->dispatch(new ResetPassword($body->string('token'), $body->string('password')));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
