<?php

declare(strict_types=1);

namespace App\Pricing\Application\Query;

/**
 * The Cardmarket link of a separate edition of a set (the versions of one finish, sold as an expansion of their own).
 */
final readonly class EditionLinkView
{
    /**
     * @param string                   $edition    the finish code of the edition
     * @param string|null              $origin     heuristic | manual; null together with the expansion when there is no link
     * @param list<ExpansionCandidate> $candidates computed on the names of the edition's versions only
     */
    public function __construct(
        public string $edition,
        public ?int $expansionId,
        public ?string $origin,
        public array $candidates,
    ) {
    }
}
