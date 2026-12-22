<?php

declare(strict_types=1);

namespace App\Tests\Unit\LegacyImport\Infrastructure;

use App\LegacyImport\Application\Port\LegacySourceNotConfigured;
use App\LegacyImport\Infrastructure\Dbal\LegacyConnectionFactory;
use PHPUnit\Framework\TestCase;

final class LegacyConnectionFactoryTest extends TestCase
{
    public function testAnEmptyUrlFailsOnlyWhenTheConnectionIsUsed(): void
    {
        $factory = new LegacyConnectionFactory('');

        $this->expectException(LegacySourceNotConfigured::class);
        $this->expectExceptionMessage("LEGACY_DATABASE_URL n'est pas défini");

        $factory->connection();
    }
}
