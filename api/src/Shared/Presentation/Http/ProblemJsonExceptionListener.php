<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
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
 * Context exceptions are translated by the tagged ExceptionProblemMapper of their context.
 * Unexpected errors never leak their message outside of debug mode.
 */
#[AsEventListener(event: KernelEvents::EXCEPTION)]
final readonly class ProblemJsonExceptionListener
{
    /**
     * @param iterable<ExceptionProblemMapper> $mappers one per bounded context
     */
    public function __construct(
        private LoggerInterface $logger,
        #[AutowireIterator(ExceptionProblemMapper::TAG)]
        private iterable $mappers,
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
        foreach ($this->mappers as $mapper) {
            $response = $mapper->toProblem($error);
            if (null !== $response) {
                return $response;
            }
        }

        return match (true) {
            $error instanceof AccessDeniedException => Problem::response(403, 'forbidden', 'Access denied.'),
            $error instanceof AuthenticationException => Problem::response(401, 'unauthenticated', 'Authentication required.'),
            $error instanceof RateLimitExceededException => self::tooManyRequests(self::secondsUntil($error->getRetryAfter())),
            $error instanceof HttpExceptionInterface => $this->http($error),
            default => $this->unexpected($error),
        };
    }

    /**
     * Whole seconds until the limiter accepts again. The limiters round the end of their window up to the whole second;
     * subtracting the truncated current time (time()) gave the window + 1 within the second that opened it. Rounding
     * the difference down keeps Retry-After within the window.
     */
    private static function secondsUntil(\DateTimeImmutable $retryAfter): int
    {
        return (int) floor((float) $retryAfter->format('U.u') - microtime(true));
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
