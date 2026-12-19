<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http;

use Symfony\Component\HttpFoundation\Request;

/**
 * Typed access to a JSON object body. The body shape is already guaranteed by JsonRequestListener;
 * a missing or wrongly typed field reads as the empty string so that the domain rejects it as invalid.
 */
final readonly class RequestBody
{
    /**
     * @param array<array-key, mixed> $data
     */
    private function __construct(private array $data)
    {
    }

    public static function fromRequest(Request $request): self
    {
        $content = $request->getContent();
        if ('' === $content) {
            return new self([]);
        }

        $decoded = json_decode($content, true);

        return new self(\is_array($decoded) ? $decoded : []);
    }

    public function string(string $key, string $default = ''): string
    {
        if (!\array_key_exists($key, $this->data)) {
            return $default;
        }

        return \is_string($this->data[$key]) ? $this->data[$key] : '';
    }
}
