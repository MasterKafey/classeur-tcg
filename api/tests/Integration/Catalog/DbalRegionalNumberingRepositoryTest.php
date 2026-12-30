<?php

declare(strict_types=1);

namespace App\Tests\Integration\Catalog;

use App\Catalog\Domain\Port\RegionalNumberingRepository;
use App\Catalog\Domain\RegionalNumbering;
use App\Catalog\Domain\SetId;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DbalRegionalNumberingRepositoryTest extends KernelTestCase
{
    private function numberings(): RegionalNumberingRepository
    {
        return self::getContainer()->get(RegionalNumberingRepository::class);
    }

    public function test_a_set_without_numbering_has_an_empty_one(): void
    {
        self::assertTrue($this->numberings()->of(SetId::generate())->isEmpty());
    }

    public function test_a_numbering_is_stored_replaced_and_removed(): void
    {
        $set = SetId::generate();
        $other = SetId::generate();
        $this->numberings()->save($other, RegionalNumbering::fromArray(['DDK-F' => ['001' => '001']]));

        $this->numberings()->save($set, RegionalNumbering::fromArray(['LDD-F' => ['001' => '001', '002' => '004'], 'LOB-G' => ['002' => '004']]));
        self::assertSame(['LDD-F' => ['001' => '001', '002' => '004'], 'LOB-G' => ['002' => '004']], $this->numberings()->of($set)->toArray());

        $this->numberings()->save($set, RegionalNumbering::fromArray(['LDD-F' => ['003' => '005']]));
        self::assertSame(['LDD-F' => ['003' => '005']], $this->numberings()->of($set)->toArray());

        $this->numberings()->save($set, RegionalNumbering::none());
        self::assertTrue($this->numberings()->of($set)->isEmpty());
        self::assertSame('001', $this->numberings()->of($other)->numberFor('DDK-F', '001'), 'the other set keeps its own');
    }
}
