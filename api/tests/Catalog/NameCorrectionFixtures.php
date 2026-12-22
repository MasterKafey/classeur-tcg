<?php

declare(strict_types=1);

namespace App\Tests\Catalog;

use App\Catalog\Domain\Card;
use App\Catalog\Domain\CardId;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\LocalizedNames;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;

final class NameCorrectionFixtures
{
    public static function set(string $code = 'LOB'): Set
    {
        return Set::list(SetId::generate(), GameCode::fromString('yugioh'), $code, 'Legend of Blue Eyes', null, 1, 'Legend of Blue Eyes', new \DateTimeImmutable('2026-01-01 00:00:00+00:00'));
    }

    public static function card(Set $set, string $number = '001'): Card
    {
        return Card::create(CardId::generate(), $set->id(), $number, LocalizedNames::fromArray(['en' => 'Dark Magician', 'fr' => 'Magicien des Ténèbres']), [], '1');
    }
}
