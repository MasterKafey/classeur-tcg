<?php

declare(strict_types=1);

namespace App\Catalog\Application\Exception;

/**
 * A stored card the source no longer lists sits on the number another stored card moves to: nothing tells where
 * what the collections hold of it belongs, so the set content is not merged.
 */
final class UnsafeRenumbering extends \RuntimeException
{
    public function __construct(public readonly string $number, public readonly string $sourceCardId)
    {
        parent::__construct(\sprintf('The stored card %s (source %s) blocks a renumbering.', $number, $sourceCardId));
    }
}
