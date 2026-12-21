<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Domain;

use App\Catalog\Domain\Card;
use App\Catalog\Domain\CardId;
use App\Catalog\Domain\Exception\InvalidLocalizedNames;
use App\Catalog\Domain\Finish;
use App\Catalog\Domain\LocalizedNames;
use App\Catalog\Domain\RarityCode;
use App\Catalog\Domain\SetId;
use PHPUnit\Framework\TestCase;

final class CardTest extends TestCase
{
    private function card(): Card
    {
        return Card::create(
            CardId::generate(),
            SetId::generate(),
            '001',
            LocalizedNames::fromArray(['en' => 'Dark Magician']),
            ['family' => 'monster', 'tags' => ['normal']],
            '46986414',
        );
    }

    public function test_create_exposes_its_data(): void
    {
        $card = $this->card();

        self::assertSame('001', $card->number());
        self::assertSame('46986414', $card->sourceCardId());
        self::assertSame(['family' => 'monster', 'tags' => ['normal']], $card->attributes());
        self::assertNull($card->imageKey());
        self::assertSame([], $card->printings());
    }

    public function test_add_printing_returns_the_new_printing(): void
    {
        $card = $this->card();

        $printing = $card->addPrinting(RarityCode::fromString('SR'), Finish::Normal);

        self::assertNotNull($printing);
        self::assertSame('SR', $printing->rarity()->toString());
        self::assertSame(Finish::Normal, $printing->finish());
        self::assertTrue($printing->cardId()->equals($card->id()));
        self::assertCount(1, $card->printings());
    }

    public function test_add_existing_printing_returns_null(): void
    {
        $card = $this->card();
        $card->addPrinting(RarityCode::fromString('SR'), Finish::Normal);

        self::assertNull($card->addPrinting(RarityCode::fromString('SR'), Finish::Normal));
        self::assertNotNull($card->addPrinting(RarityCode::fromString('UR'), Finish::Normal));
        self::assertCount(2, $card->printings());
    }

    public function test_rename_replaces_names_but_keeps_english_required(): void
    {
        $card = $this->card();

        $card->rename(LocalizedNames::fromArray(['en' => 'Dark Magician', 'fr' => 'Magicien Sombre']));

        self::assertSame('Magicien Sombre', $card->names()->get('fr'));

        $card->rename(LocalizedNames::fromArray(['en' => 'Dark Magician']));

        self::assertNull($card->names()->get('fr'));
        self::assertSame('Dark Magician', $card->names()->get('en'));
    }

    public function test_change_attributes_and_attach_image(): void
    {
        $card = $this->card();

        $card->changeAttributes(['family' => 'spell', 'tags' => ['quick-play']]);
        $card->attachImage('yugioh/MAMO/001.jpg');

        self::assertSame(['family' => 'spell', 'tags' => ['quick-play']], $card->attributes());
        self::assertSame('yugioh/MAMO/001.jpg', $card->imageKey());
    }

    public function test_a_failed_image_attempt_is_recorded(): void
    {
        $card = $this->card();
        self::assertNull($card->imageAttemptedAt());

        $card->recordImageAttempt(new \DateTimeImmutable('2026-12-20 04:30:00+00:00'));

        self::assertEquals(new \DateTimeImmutable('2026-12-20 04:30:00+00:00'), $card->imageAttemptedAt());
        self::assertNull($card->imageKey());
    }

    public function test_validate_name_returns_true_then_false_the_second_time(): void
    {
        $card = $this->card();

        self::assertTrue($card->validateName('fr', 'Magicien Sombre'));
        self::assertFalse($card->validateName('fr', 'Magicien Sombre'));

        self::assertSame('Magicien Sombre', $card->names()->get('fr'));
        self::assertSame(['fr' => 'Magicien Sombre'], $card->validatedNames());
    }

    public function test_validating_the_current_name_protects_it_without_changing_it(): void
    {
        $card = Card::create(CardId::generate(), SetId::generate(), '001', LocalizedNames::fromArray(['en' => 'Dark Magician', 'fr' => 'Magicien Sombre']), [], '1');

        self::assertFalse($card->validateName('fr', '  Magicien Sombre '), 'the name did not change');
        self::assertSame(['fr' => 'Magicien Sombre'], $card->validatedNames(), 'but it is protected');

        $card->rename(LocalizedNames::fromArray(['en' => 'Dark Magician', 'fr' => 'Magicien Noir']));

        self::assertSame('Magicien Sombre', $card->names()->get('fr'), 'the hand-typed name wins over the source');

        self::assertFalse($card->validateName('fr', 'Magicien Sombre'));
        self::assertSame(['fr' => 'Magicien Sombre'], $card->validatedNames());
    }

    public function test_validate_name_refuses_an_unknown_language_or_a_blank_name(): void
    {
        $card = $this->card();

        foreach ([['xx', 'Nom'], ['fr', '  ']] as [$language, $name]) {
            try {
                $card->validateName($language, $name);
                self::fail('expected InvalidLocalizedNames');
            } catch (InvalidLocalizedNames) {
            }
        }
        self::assertSame([], $card->validatedNames());
    }

    public function test_rename_keeps_the_validated_names_and_updates_the_others(): void
    {
        $card = $this->card();
        $card->validateName('fr', 'Magicien Sombre');

        $card->rename(LocalizedNames::fromArray(['en' => 'Dark Magician (new)', 'fr' => 'Magicien des Ténèbres', 'de' => 'Dunkler Magier']));

        self::assertSame(['en' => 'Dark Magician (new)', 'fr' => 'Magicien Sombre', 'de' => 'Dunkler Magier'], $card->names()->toArray());

        $card->rename(LocalizedNames::fromArray(['en' => 'Dark Magician']));

        self::assertSame('Magicien Sombre', $card->names()->get('fr'), 'kept even when the source drops the language');
        self::assertSame(['fr' => 'Magicien Sombre'], $card->validatedNames());
    }
}
