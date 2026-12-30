<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

use App\Catalog\Application\FrenchEditions;
use App\Shared\Application\QueryHandler;

/**
 * Malformed or unknown ids are ignored; a set without a French edition is absent.
 */
final readonly class GetFrenchEditionsHandler implements QueryHandler
{
    public function __construct(private FrenchEditions $editions)
    {
    }

    /**
     * @return array<string, FrenchEditionView> by set id
     */
    public function __invoke(GetFrenchEditions $query): array
    {
        return $this->editions->of($query->setIds);
    }
}
