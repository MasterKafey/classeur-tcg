<?php

declare(strict_types=1);

namespace App\Catalog\Application\Exception;

/**
 * A card image could not be downloaded (unreachable, refused URL, not a JPEG...). Never fatal to a synchronisation.
 */
final class ImageUnavailable extends \RuntimeException
{
}
