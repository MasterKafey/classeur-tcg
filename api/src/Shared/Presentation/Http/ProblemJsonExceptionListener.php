<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http;

use App\Identity\Application\Exception\InvalidCredentials;
use App\Identity\Domain\Exception\AccountBlocked;
use App\Identity\Domain\Exception\CannotBlockSelf;
use App\Identity\Domain\Exception\InvalidCardLanguage;
use App\Identity\Domain\Exception\InvalidDisplayName;
use App\Identity\Domain\Exception\InvalidEmail;
use App\Identity\Domain\Exception\InvalidPassword;
use App\Identity\Domain\Exception\InvalidToken;
use App\Identity\Domain\Exception\LastAdmin;
use App\Identity\Domain\Exception\UserNotFound;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\RateLimiter\Exception\RateLimitExceededException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\Exception\AuthenticationException;

/**
 * Turns every exception raised under /api into an application/problem+json response.
 * Unexpected errors never leak their message outside of debug mode.
 */
#[AsEventListener(event: KernelEvents::EXCEPTION)]
final readonly class ProblemJsonExceptionListener
{
    public function __construct(
        private LoggerInterface $logger,
        #[Autowire('%kernel.debug%')]
        private bool $debug,
    ) {
    }

    public function __invoke(ExceptionEvent $event): void
    {
        if (!str_starts_with($event->getRequest()->getPathInfo(), '/api')) {
            return;
        }

        $event->setResponse($this->respond($event->getThrowable()));
    }

    private function respond(\Throwable $error): JsonResponse
    {
        return match (true) {
            $error instanceof InvalidEmail => self::violation('email', 'invalid_email'),
            $error instanceof InvalidDisplayName => self::violation('displayName', 'invalid_display_name'),
            $error instanceof InvalidPassword => self::violation('password', 'invalid_password'),
            $error instanceof InvalidCardLanguage => self::violation('cardLanguage', 'invalid_card_language'),
            $error instanceof InvalidToken => Problem::response(400, 'invalid_token', 'The token is invalid or expired.'),
            $error instanceof InvalidCredentials => Problem::response(401, 'invalid_credentials', 'Invalid credentials.'),
            $error instanceof UserNotFound => Problem::response(404, 'not_found', 'Not found.'),
            $error instanceof LastAdmin => Problem::response(409, 'last_admin', 'At least one active administrator must remain.'),
            $error instanceof CannotBlockSelf => Problem::response(409, 'cannot_block_self', 'You cannot block your own account.'),
            $error instanceof AccountBlocked => Problem::response(403, 'account_blocked', 'This account is blocked.'),
            $error instanceof AccessDeniedException => Problem::response(403, 'forbidden', 'Access denied.'),
            $error instanceof AuthenticationException => Problem::response(401, 'unauthenticated', 'Authentication required.'),
            $error instanceof RateLimitExceededException => self::tooManyRequests($error->getRetryAfter()->getTimestamp() - time()),
            $error instanceof HttpExceptionInterface => $this->http($error),
            default => $this->unexpected($error),
        };
    }

    private static function violation(string $field, string $code): JsonResponse
    {
        return Problem::response(422, 'validation_failed', 'The request is invalid.', [['field' => $field, 'code' => $code]]);
    }

    private static function tooManyRequests(int $retryAfter): JsonResponse
    {
        return Problem::response(429, 'too_many_requests', 'Too many requests.', headers: ['Retry-After' => (string) max(1, $retryAfter)]);
    }

    private function http(HttpExceptionInterface $error): JsonResponse
    {
        $status = $error->getStatusCode();
        if ($status >= 500) {
            return $this->unexpected($error);
        }

        $code = match ($status) {
            401 => 'unauthenticated',
            403 => 'forbidden',
            404 => 'not_found',
            405 => 'method_not_allowed',
            415 => 'json_required',
            429 => 'too_many_requests',
            default => 'bad_request',
        };

        $headers = [];
        foreach ($error->getHeaders() as $name => $value) {
            if (\is_string($value)) {
                $headers[(string) $name] = $value;
            }
        }

        return Problem::response($status, $code, Response::$statusTexts[$status] ?? 'Error', headers: $headers);
    }

    private function unexpected(\Throwable $error): JsonResponse
    {
        $this->logger->error('Unhandled exception in the API.', ['exception' => $error]);

        return Problem::response(500, 'internal_error', 'Internal server error.', detail: $this->debug ? $error->getMessage() : null);
    }
}
