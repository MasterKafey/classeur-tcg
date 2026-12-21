<?php

declare(strict_types=1);

namespace App\Tests\Unit\LegacyImport;

use App\Catalog\Application\Command\SyncSetList;
use App\Catalog\Application\Command\SyncSetNow;
use App\Catalog\Application\Command\ValidateCardName;
use App\Collection\Application\Command\FollowSet;
use App\Collection\Application\Command\ImportHoldings;
use App\Collection\Domain\Exception\QuantityLimitReached;
use App\LegacyImport\Application\CollectionImportFailed;
use App\LegacyImport\Application\ImportLegacyData;
use App\LegacyImport\Application\ImportRefused;
use App\LegacyImport\Application\ImportReport;
use App\LegacyImport\Application\Port\LegacyCard;
use App\LegacyImport\Application\Port\LegacyHolding;
use App\LegacyImport\Application\Port\LegacyPrice;
use App\LegacyImport\Application\Port\LegacySet;
use App\LegacyImport\Application\Port\LegacySource;
use App\LegacyImport\Application\SetReport;
use App\Pricing\Application\Command\LinkSetToExpansion;
use App\Pricing\Application\Command\RefreshPrices;
use App\Tests\LegacyImport\FakeClasseur;
use App\Tests\LegacyImport\InMemory\InMemoryLegacySource;
use PHPUnit\Framework\TestCase;

/**
 * Synthetic sets AAA (ready in Classeur) and BBB (only listed: loaded by the import).
 */
final class ImportLegacyDataTest extends TestCase
{
    private const USER = '0190c000-0000-7000-8000-000000000001';
    private const EMAIL = 'jean@exemple.fr';
    private const AAA = '0190c000-0000-7000-8000-0000000000a0';
    private const BBB = '0190c000-0000-7000-8000-0000000000b0';
    private const AAA_001_C = '0190c000-0000-7000-8000-0000000a001c';
    private const AAA_001_SR = '0190c000-0000-7000-8000-0000000a0015';
    private const AAA_002_R = '0190c000-0000-7000-8000-0000000a002r';
    private const BBB_A01_UR = '0190c000-0000-7000-8000-00000000ba01';
    private const CARD_AAA_001 = '0190c000-0000-7000-8000-00000000ca01';
    private const CARD_AAA_002 = '0190c000-0000-7000-8000-00000000ca02';
    private const CARD_BBB_A01 = '0190c000-0000-7000-8000-00000000cb01';

    private FakeClasseur $classeur;
    private InMemoryLegacySource $legacy;

    protected function setUp(): void
    {
        $this->classeur = (new FakeClasseur())
            ->addUser(self::USER, self::EMAIL)
            ->addSet(self::AAA, 'AAA', 'ready', [
                [self::AAA_001_C, self::CARD_AAA_001, '001', 'C', 'Ancien nom'],
                [self::AAA_001_SR, self::CARD_AAA_001, '001', 'SR', 'Ancien nom'],
                [self::AAA_002_R, self::CARD_AAA_002, '002', 'R', 'Déjà juste'],
            ])
            ->addSet(self::BBB, 'BBB', 'listed', [
                [self::BBB_A01_UR, self::CARD_BBB_A01, 'A01', 'UR', 'Nom de la source'],
            ]);

        $this->legacy = (new InMemoryLegacySource())
            ->addUser('jean')
            ->addSet(new LegacySet('AAA', 'Set AAA', 'fr', 9901))
            ->addSet(new LegacySet('BBB', 'Set BBB', 'fr', null))
            ->addCard(new LegacyCard('AAA', '001', 'Card 001', 'Nom validé', ['C', 'SR']))
            ->addCard(new LegacyCard('AAA', '002', 'Card 002', 'Déjà juste', ['R']))
            ->addCard(new LegacyCard('BBB', 'a01', 'Card A01', null, ['UR']))
            ->addHolding('jean', new LegacyHolding('AAA', '001', 'C', 2))
            ->addHolding('jean', new LegacyHolding('AAA', '001', 'SR', 1))
            ->addHolding('jean', new LegacyHolding('AAA', '002', 'R', 4))
            ->addHolding('jean', new LegacyHolding('BBB', 'a01', 'UR', 3))
            ->addPrice(new LegacyPrice('2026-01-10', 'AAA', '001', 'C', 0.12, 0.02, 0.1, null, 0.11, 0.12))
            ->addPrice(new LegacyPrice('2026-01-10', 'BBB', 'a01', 'UR', 3.5, 2.0, 3.2, 3.4, 3.3, 3.1))
            ->addPrice(new LegacyPrice('2026-01-11', 'BBB', 'a01', 'UR', 3.6, 2.1, 3.3, 3.5, 3.4, 3.2));
    }

    public function test_a_full_import_brings_everything_and_reports_every_copy(): void
    {
        $report = $this->import();

        self::assertEquals([new SyncSetNow(self::BBB)], $this->classeur->dispatchedOf(SyncSetNow::class));
        self::assertSame('ready', $this->classeur->status('BBB'));
        self::assertSame([], $this->classeur->dispatchedOf(SyncSetList::class));
        self::assertEquals([new FollowSet(self::USER, self::AAA), new FollowSet(self::USER, self::BBB)], $this->classeur->dispatchedOf(FollowSet::class));

        self::assertEquals([new ImportHoldings(self::USER, [
            ['printingId' => self::AAA_001_C, 'language' => 'fr', 'quantity' => 2],
            ['printingId' => self::AAA_001_SR, 'language' => 'fr', 'quantity' => 1],
            ['printingId' => self::AAA_002_R, 'language' => 'fr', 'quantity' => 4],
            ['printingId' => self::BBB_A01_UR, 'language' => 'fr', 'quantity' => 3],
        ])], $this->classeur->dispatchedOf(ImportHoldings::class));

        // A card has one name: validated once, whatever the number of its printings.
        self::assertEquals([
            new ValidateCardName(self::CARD_AAA_001, 'fr', 'Nom validé'),
            new ValidateCardName(self::CARD_AAA_002, 'fr', 'Déjà juste'),
        ], $this->classeur->dispatchedOf(ValidateCardName::class));
        self::assertSame('Nom validé', $this->classeur->frenchNames[self::CARD_AAA_001]);

        self::assertEquals([
            ['printingId' => self::AAA_001_C, 'setId' => self::AAA, 'game' => 'yugioh', 'date' => '2026-01-10', 'avg' => 0.12, 'low' => 0.02, 'trend' => 0.1, 'avg1' => null, 'avg7' => 0.11, 'avg30' => 0.12],
        ], array_values(array_filter($this->classeur->prices, static fn (array $row): bool => self::AAA === $row['setId'])));
        self::assertCount(3, $this->classeur->prices);

        self::assertEquals([new LinkSetToExpansion(self::AAA, 9901)], $this->classeur->dispatchedOf(LinkSetToExpansion::class));
        self::assertEquals([new RefreshPrices('yugioh', [self::AAA, self::BBB])], $this->classeur->queued);

        self::assertFalse($report->dryRun);
        self::assertSame('jean', $report->legacyUser);
        self::assertEquals([
            new SetReport('AAA', SetReport::READY, 7, 7, 0, 1, 1, 1),
            new SetReport('BBB', SetReport::LOADED, 3, 3, 0, 0, 0, 2),
        ], $report->sets);
        self::assertSame([], $report->unmatched);
        self::assertSame(4, $report->linesImported);
        self::assertSame(0, $report->linesAlreadyImported);
        self::assertSame(['AAA'], $report->linkedSets);
        self::assertTrue($report->isComplete());
        self::assertSame(10, $report->legacyCopies());
        self::assertSame(10, $report->importedCopies());
    }

    public function test_a_replay_adds_nothing_and_reports_the_same_copies(): void
    {
        $first = $this->import();
        $dispatchedBefore = \count($this->classeur->dispatched);
        $imported = $this->classeur->imported;
        $prices = $this->classeur->prices;

        $second = $this->import();

        self::assertSame($imported, $this->classeur->imported);
        self::assertSame($prices, $this->classeur->prices);
        $replayed = \array_slice($this->classeur->dispatched, $dispatchedBefore);
        self::assertSame([], array_filter($replayed, static fn (object $c): bool => $c instanceof SyncSetNow || $c instanceof LinkSetToExpansion));
        self::assertSame(0, $second->linesImported);
        self::assertSame(4, $second->linesAlreadyImported);
        self::assertSame([], $second->linkedSets);
        self::assertEquals([
            new SetReport('AAA', SetReport::READY, 7, 7, 0, 0, 2, 0),
            new SetReport('BBB', SetReport::READY, 3, 3, 0, 0, 0, 0),
        ], $second->sets);
        self::assertSame(array_map(static fn (SetReport $s): array => [$s->legacyCopies, $s->importedCopies], $first->sets), array_map(static fn (SetReport $s): array => [$s->legacyCopies, $s->importedCopies], $second->sets));
        self::assertTrue($second->isComplete());
    }

    public function test_a_line_without_printing_is_listed_and_the_others_are_imported(): void
    {
        $this->legacy
            ->addHolding('jean', new LegacyHolding('AAA', '002', 'UR', 2))
            ->addHolding('jean', new LegacyHolding('AAA', '099', 'C', 1))
            ->addPrice(new LegacyPrice('2026-01-10', 'AAA', '002', 'UR', 9.0, 8.0, 9.0, 9.0, 9.0, 9.0));

        $report = $this->import();

        self::assertCount(4, $this->classeur->dispatchedOf(ImportHoldings::class)[0]->lines);
        self::assertCount(3, $this->classeur->prices);
        self::assertSame(['AAA 002 UR ×2 (rareté absente)', 'AAA 099 C ×1 (numéro absent)'], array_map(strval(...), $report->unmatched));
        self::assertEquals(new SetReport('AAA', SetReport::READY, 10, 7, 2, 1, 1, 1), $report->sets[0]);
        self::assertFalse($report->isComplete());
        self::assertSame(3, $report->unmatchedCopies());
    }

    public function test_a_set_missing_from_the_catalog_is_looked_for_after_one_set_list_sync(): void
    {
        $this->classeur->addSet('0190c000-0000-7000-8000-0000000000c0', 'CCC', 'ready', [
            ['0190c000-0000-7000-8000-0000000c001c', '0190c000-0000-7000-8000-00000000cc01', '001', 'C', 'Nom'],
        ], onlyAfterSetListSync: true);
        $this->legacy
            ->addSet(new LegacySet('CCC', 'Set CCC', 'fr', null))
            ->addSet(new LegacySet('DDD', 'Set DDD', 'fr', null))
            ->addHolding('jean', new LegacyHolding('CCC', '001', 'C', 1))
            ->addHolding('jean', new LegacyHolding('DDD', '001', 'C', 5));

        $report = $this->import();

        self::assertCount(1, $this->classeur->dispatchedOf(SyncSetList::class));
        self::assertEquals(new SetReport('CCC', SetReport::READY, 1, 1, 0, 0, 0, 0), $report->sets[2]);
        self::assertEquals(new SetReport('DDD', SetReport::MISSING, 5, 0, 1, 0, 0, 0), $report->sets[3]);
        self::assertSame(['DDD 001 C ×5 (extension absente du catalogue)'], array_map(strval(...), $report->unmatched));
    }

    public function test_an_unknown_classeur_user_stops_before_any_command(): void
    {
        $this->expectRefusal("Inscris-toi d'abord sur le site avec cette adresse.", fn () => $this->import('inconnu@exemple.fr'));
    }

    public function test_an_account_not_confirmed_yet_stops_before_any_command(): void
    {
        $this->classeur->addUser('0190c000-0000-7000-8000-000000000002', 'attente@exemple.fr', 'pending');

        $this->expectRefusal("Confirme d'abord ton compte (lien reçu par e-mail).", fn () => $this->import('attente@exemple.fr'));
    }

    public function test_several_old_accounts_require_the_legacy_user_option(): void
    {
        $this->legacy->addUser('marie');

        $this->expectRefusal("L'ancienne base a plusieurs comptes : précise --legacy-user parmi jean, marie.", fn () => $this->import());
    }

    public function test_the_legacy_user_is_found_whatever_its_case_and_an_unknown_one_is_refused(): void
    {
        $this->legacy->addUser('marie');

        self::assertSame('jean', $this->import(legacyUser: 'JEAN')->legacyUser);
        $this->classeur->dispatched = [];
        $this->classeur->queued = [];
        $this->expectRefusal("Pas de compte « paul » dans l'ancienne base (comptes : jean, marie).", fn () => $this->import(legacyUser: 'paul'));
    }

    public function test_fewer_copies_imported_than_in_the_old_site_leave_the_import_incomplete(): void
    {
        // A previous import already brought this printing, with fewer copies than the old site now holds.
        $this->classeur->imported[self::AAA_001_C.'|fr'] = 1;

        $report = $this->import();

        self::assertSame([], $report->unmatched);
        self::assertEquals(new SetReport('AAA', SetReport::READY, 7, 6, 0, 1, 1, 1), $report->sets[0]);
        self::assertFalse($report->sets[0]->isComplete());
        self::assertTrue($report->sets[1]->isComplete());
        self::assertFalse($report->isComplete());
    }

    public function test_a_line_without_copy_is_ignored(): void
    {
        $legacy = $this->legacy;
        $source = new class($legacy) implements LegacySource {
            public function __construct(private InMemoryLegacySource $inner)
            {
            }

            public function users(): array
            {
                return $this->inner->users();
            }

            public function sets(): array
            {
                return $this->inner->sets();
            }

            public function cards(): array
            {
                return $this->inner->cards();
            }

            public function holdings(string $legacyUser): array
            {
                // A source that does not filter: the SR line comes with no copy.
                return array_map(
                    static fn (LegacyHolding $h): LegacyHolding => 'SR' === $h->rarity ? new LegacyHolding($h->setCode, $h->number, $h->rarity, 0) : $h,
                    $this->inner->holdings($legacyUser),
                );
            }

            public function prices(): array
            {
                return $this->inner->prices();
            }
        };

        $report = $this->import(source: $source);

        self::assertSame(
            [self::AAA_001_C, self::AAA_002_R, self::BBB_A01_UR],
            array_column($this->classeur->dispatchedOf(ImportHoldings::class)[0]->lines, 'printingId'),
        );
        self::assertSame([], $report->unmatched);
        self::assertEquals(new SetReport('AAA', SetReport::READY, 6, 6, 0, 1, 1, 1), $report->sets[0]);
        self::assertTrue($report->isComplete());
    }

    public function test_a_refused_collection_import_is_reported_clearly(): void
    {
        $this->classeur->failImportWith = new QuantityLimitReached();

        try {
            $this->import();
            self::fail('The import should have failed.');
        } catch (CollectionImportFailed $failed) {
            self::assertSame('une quantité dépasserait le plafond d\'exemplaires d\'une version.', $failed->getMessage());
            self::assertInstanceOf(QuantityLimitReached::class, $failed->getPrevious());
        }
    }

    public function test_a_dry_run_writes_nothing_and_still_reports(): void
    {
        $report = $this->import(dryRun: true);

        self::assertSame([], $this->classeur->dispatched);
        self::assertSame([], $this->classeur->queued);
        self::assertTrue($report->dryRun);
        self::assertEquals([
            // What would be imported: names compared with the current ones, prices that match a printing.
            new SetReport('AAA', SetReport::READY, 7, 7, 0, 1, 1, 1),
            new SetReport('BBB', SetReport::TO_LOAD, 3, 0, 1, 0, 0, 0),
        ], $report->sets);
        self::assertSame(['BBB a01 UR ×3 (extension à charger)'], array_map(strval(...), $report->unmatched));
        self::assertSame(['AAA'], $report->linkedSets);
        self::assertFalse($report->isComplete());
    }

    private function import(string $email = self::EMAIL, ?string $legacyUser = null, bool $dryRun = false, ?LegacySource $source = null): ImportReport
    {
        return (new ImportLegacyData($source ?? $this->legacy, $this->classeur, $this->classeur, $this->classeur))($email, $legacyUser, $dryRun);
    }

    private function expectRefusal(string $message, \Closure $import): void
    {
        try {
            $import();
            self::fail('The import should have been refused.');
        } catch (ImportRefused $refused) {
            self::assertSame($message, $refused->getMessage());
        }
        self::assertSame([], $this->classeur->dispatched);
        self::assertSame([], $this->classeur->queued);
    }
}
