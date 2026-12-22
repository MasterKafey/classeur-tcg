<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * CSRF defence of the API (see ADR 0002): every /api request that may change state must be sent as
 * JSON, which a cross-site HTML form cannot do, and its body must be a valid JSON object.
 * Runs before the firewall (priority 8) so that no authenticator ever sees a non-JSON request.
 */
#[AsEventListener(event: KernelEvents::REQUEST, priority: 16)]
final class JsonRequestListener
{
    private const SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || !str_starts_with($request->getPathInfo(), '/api')) {
            return;
        }
        if (\in_array($request->getMethod(), self::SAFE_METHODS, true)) {
            return;
        }

        $mediaType = strtolower(trim(explode(';', (string) $request->headers->get('Content-Type'))[0]));
        if ('application/json' !== $mediaType) {
            $event->setResponse(Problem::response(415, 'json_required', 'The request must be sent as application/json.'));

            return;
        }

        $content = $request->getContent();
        if ('' === $content) {
            return;
        }

        $decoded = json_decode($content);
        if (!\is_object($decoded)) {
            $event->setResponse(Problem::response(400, 'invalid_json', 'The request body is not a valid JSON object.'));
        }
    }
}
