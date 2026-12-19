<?php

declare(strict_types=1);

namespace App\Identity\Presentation\Http;

use App\Identity\Domain\Email;
use App\Identity\Domain\Exception\InvalidEmail;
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
final readonly class RegisterController
{
    public function __construct(
        private CommandBus $commands,
        private RateLimiterFactoryInterface $registrationLimiter,
        private RateLimiterFactoryInterface $registrationEmailLimiter,
    ) {
    }

    #[Route('/api/auth/register', name: 'api_auth_register', methods: ['POST'])]
    #[OA\Post(summary: 'Create an account', description: 'Always answers 202 for a valid request, whether or not the e-mail is already registered.')]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(ref: new Model(type: RegisterRequest::class)))]
    #[OA\Response(response: 202, description: 'Accepted: a confirmation e-mail is on its way.')]
    #[ProblemDoc(422, 'Invalid field (violations).')]
    #[ProblemDoc(429, 'Too many registrations from this IP address or for this e-mail address (too_many_requests).')]
    public function __invoke(Request $request): Response
    {
        $this->registrationLimiter->create($request->getClientIp())->consume()->ensureAccepted();

        $registration = RegisterRequest::fromBody(RequestBody::fromRequest($request));
        try {
            $email = Email::fromString($registration->email)->toString();
        } catch (InvalidEmail) {
            $email = null; // reported as a violation by the command below, without consuming the address budget
        }
        if (null !== $email) {
            $this->registrationEmailLimiter->create('register:'.$email)->consume()->ensureAccepted();
        }

        $this->commands->dispatch($registration->toCommand());

        return new Response(status: Response::HTTP_ACCEPTED);
    }
}
