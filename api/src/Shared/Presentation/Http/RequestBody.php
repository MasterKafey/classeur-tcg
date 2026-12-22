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

    /**
     * Null when the field is absent or null; a wrongly typed value reads as the empty string, which the domain rejects.
     */
    public function optionalString(string $key): ?string
    {
        if (!isset($this->data[$key])) {
            return null;
        }

        return \is_string($this->data[$key]) ? $this->data[$key] : '';
    }

    /**
     * Null when the field is absent or is not a JSON boolean.
     */
    public function bool(string $key): ?bool
    {
        return isset($this->data[$key]) && \is_bool($this->data[$key]) ? $this->data[$key] : null;
    }

    /**
     * Null when the field is absent or is not a JSON integer.
     */
    public function int(string $key): ?int
    {
        return isset($this->data[$key]) && \is_int($this->data[$key]) ? $this->data[$key] : null;
    }

    /**
     * Whether the field is present and a JSON string (the empty string is one).
     */
    public function hasString(string $key): bool
    {
        return \is_string($this->data[$key] ?? null);
    }

    public function string(string $key, string $default = ''): string
    {
        if (!\array_key_exists($key, $this->data)) {
            return $default;
        }

        return \is_string($this->data[$key]) ? $this->data[$key] : '';
    }
}
