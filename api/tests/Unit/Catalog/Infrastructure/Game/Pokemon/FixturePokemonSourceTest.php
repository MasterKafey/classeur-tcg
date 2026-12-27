<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Infrastructure\Game\Pokemon;

use App\Catalog\Infrastructure\Game\Pokemon\FixturePokemonSource;
use App\Catalog\Infrastructure\Game\Pokemon\PokemonRules;
use PHPUnit\Framework\TestCase;

final class FixturePokemonSourceTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/fixture-pokemon-'.bin2hex(random_bytes(4));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        foreach ((array) glob($this->directory.'/*') as $file) {
            unlink((string) $file);
        }
        rmdir($this->directory);
    }

    /**
     * @param list<array<string, mixed>> $variants
     *
     * @return list<array{string, string, ?int}> finish, rarity and Cardmarket id of each printing
     */
    private function printingsOf(array $variants): array
    {
        $card = ['id' => 'tst-001', 'localId' => '001', 'names' => ['fr' => 'A', 'en' => 'A'], 'rarity' => 'Hyper rare', 'variants_detailed' => $variants];
        file_put_contents($this->directory.'/TST.json', json_encode([$card]));

        $cards = (new FixturePokemonSource($this->directory, new PokemonRules()))->fetchSet('TST', 'TST');

        return array_map(static fn ($p): array => [$p->finish->value, $p->rarity->toString(), $p->cardmarketId], $cards[0]->printings);
    }

    public function test_a_gold_holo_alone_is_the_normal_version(): void
    {
        self::assertSame([['normal', 'HR', 826118]], $this->printingsOf([['type' => 'Holo', 'foil' => 'Or', 'cardmarket' => 826118]]));
    }

    public function test_a_card_without_any_known_version_keeps_one_normal_with_its_rarity(): void
    {
        self::assertSame([['normal', 'HR', null]], $this->printingsOf([['type' => 'Reverse', 'foil' => 'Etoile', 'cardmarket' => 5]]));
        self::assertSame([['normal', 'HR', null]], $this->printingsOf([]));
    }

    public function test_set_references_are_stable(): void
    {
        self::assertTrue((new FixturePokemonSource($this->directory, new PokemonRules()))->hasStableSetRefs(), 'it stands for TCGdex');
    }
}
