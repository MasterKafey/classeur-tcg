<?php

declare(strict_types=1);

namespace App\Catalog\Domain;

use App\Catalog\Domain\Exception\InvalidLocalizedNames;

final readonly class LocalizedNames
{
    private const LANGUAGES = ['fr', 'en', 'de', 'it', 'es', 'pt'];

    /**
     * @param array<string, string> $names
     */
    private function __construct(private array $names)
    {
    }

    /**
     * Keeps the supported languages with a non-blank name; English is required.
     *
     * @param array<string, string> $names
     */
    public static function fromArray(array $names): self
    {
        $kept = [];
        foreach ($names as $language => $name) {
            $name = trim($name);
            if ('' !== $name && \in_array((string) $language, self::LANGUAGES, true)) {
                $kept[(string) $language] = $name;
            }
        }

        if (!isset($kept['en'])) {
            throw new InvalidLocalizedNames();
        }

        return new self($kept);
    }

    public static function supports(string $language): bool
    {
        return \in_array($language, self::LANGUAGES, true);
    }

    /**
     * The same names, with $name for $language (added or replaced).
     */
    public function with(string $language, string $name): self
    {
        return self::fromArray([...$this->names, $language => $name]);
    }

    /**
     * These names with $overrides on top (replacing the same languages, adding the others).
     *
     * @param array<string, string> $overrides
     */
    public function overriddenBy(array $overrides): self
    {
        return self::fromArray(array_merge($this->names, $overrides));
    }

    public function get(string $language): ?string
    {
        return $this->names[$language] ?? null;
    }

    /**
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return $this->names;
    }
}
