<?php

declare(strict_types=1);

namespace App\Tests\Integration\LegacyImport;

use App\LegacyImport\Application\Port\LegacyCard;
use App\LegacyImport\Application\Port\LegacyHolding;
use App\LegacyImport\Application\Port\LegacyPrice;
use App\LegacyImport\Application\Port\LegacySet;
use App\LegacyImport\Infrastructure\Dbal\DbalLegacySource;
use App\LegacyImport\Infrastructure\Dbal\LegacyConnectionFactory;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DriverException;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The schema of the old site (site/base.py, tables read only) is created in a temporary PostgreSQL schema of the
 * test database, filled with synthetic rows, and the source reads it through its own read-only connection.
 */
final class DbalLegacySourceTest extends KernelTestCase
{
    private const string SCHEMA = 'legacy_test';

    private Connection $admin;
    private Connection $sourceConnection;
    private DbalLegacySource $source;

    protected function setUp(): void
    {
        $this->admin = $this->newConnection();
        $this->admin->executeStatement('DROP SCHEMA IF EXISTS '.self::SCHEMA.' CASCADE');
        $this->admin->executeStatement('CREATE SCHEMA '.self::SCHEMA);
        $this->admin->executeStatement('SET search_path TO '.self::SCHEMA);
        $this->admin->executeStatement(<<<'SQL'
            CREATE TABLE raretes (code text PRIMARY KEY, nom text NOT NULL, court text NOT NULL, ordre integer NOT NULL);
            CREATE TABLE extensions (
                code text PRIMARY KEY, nom text NOT NULL, langue text NOT NULL DEFAULT 'FR', date_sortie date,
                nb_cartes integer NOT NULL DEFAULT 0, id_cardmarket integer, etat text NOT NULL DEFAULT 'pret',
                message text, ajoutee_le timestamptz NOT NULL DEFAULT now(), maj_le timestamptz
            );
            CREATE TABLE cartes (
                extension text NOT NULL REFERENCES extensions(code), numero text NOT NULL, nom_en text NOT NULL,
                nom_fr text, type text NOT NULL, famille text NOT NULL, id_carte integer,
                raretes text[] NOT NULL DEFAULT '{}', PRIMARY KEY (extension, numero)
            );
            CREATE TABLE utilisateurs (
                id serial PRIMARY KEY, identifiant text NOT NULL, nom text NOT NULL, mot_de_passe text NOT NULL,
                admin boolean NOT NULL DEFAULT false, cree_le timestamptz NOT NULL DEFAULT now(), derniere_connexion timestamptz
            );
            CREATE TABLE possessions (
                utilisateur_id integer NOT NULL REFERENCES utilisateurs(id), extension text NOT NULL, numero text NOT NULL,
                rarete text NOT NULL REFERENCES raretes(code), quantite integer NOT NULL DEFAULT 0 CHECK (quantite >= 0),
                PRIMARY KEY (utilisateur_id, extension, numero, rarete),
                FOREIGN KEY (extension, numero) REFERENCES cartes(extension, numero)
            );
            CREATE TABLE cotes (
                date date NOT NULL, extension text NOT NULL, numero text NOT NULL, rarete text NOT NULL, id_produit integer,
                avg double precision, low double precision, trend double precision,
                avg1 double precision, avg7 double precision, avg30 double precision,
                PRIMARY KEY (date, extension, numero, rarete),
                FOREIGN KEY (extension, numero) REFERENCES cartes(extension, numero)
            );
            INSERT INTO raretes (code, nom, court, ordre) VALUES ('C', 'Commune', 'C', 1), ('R', 'Rare', 'R', 2), ('SR', 'Super Rare', 'SR', 3);
            INSERT INTO extensions (code, nom, langue, id_cardmarket) VALUES ('TST1', 'Extension de test', 'FR', 4242);
            INSERT INTO extensions (code, nom, langue, id_cardmarket) VALUES ('TST2', 'Autre extension', 'EN', NULL);
            INSERT INTO cartes (extension, numero, nom_en, nom_fr, type, famille, raretes) VALUES
                ('TST1', 'FR001', 'Test Dragon', 'Dragon de Test', 'Monstre', 'monstre', '{C,SR}'),
                ('TST1', 'FR002', 'Test Spell', NULL, 'Magie', 'magie', '{R}'),
                ('TST2', 'EN001', 'Other Card', '', 'Piège', 'piege', '{}');
            INSERT INTO utilisateurs (identifiant, nom, mot_de_passe) VALUES ('alpha', 'Alpha', 'x'), ('beta', 'Beta', 'x');
            INSERT INTO possessions (utilisateur_id, extension, numero, rarete, quantite) VALUES
                (1, 'TST1', 'FR001', 'C', 3),
                (1, 'TST1', 'FR001', 'SR', 0),
                (1, 'TST1', 'FR002', 'R', 1),
                (2, 'TST2', 'EN001', 'C', 5);
            INSERT INTO cotes (date, extension, numero, rarete, avg, low, trend, avg1, avg7, avg30) VALUES
                ('2026-05-01', 'TST1', 'FR001', 'SR', 1.5, 0.2, 1.25, NULL, 1.1, 0.95),
                ('2026-05-02', 'TST1', 'FR002', 'R', NULL, NULL, NULL, NULL, NULL, NULL);
            SQL);

        $this->sourceConnection = $this->newConnection();
        $this->sourceConnection->executeStatement('SET search_path TO '.self::SCHEMA);
        $this->source = new DbalLegacySource(LegacyConnectionFactory::fromConnection($this->sourceConnection), new NullLogger());
    }

    protected function tearDown(): void
    {
        $this->sourceConnection->close();
        $this->admin->executeStatement('DROP SCHEMA IF EXISTS '.self::SCHEMA.' CASCADE');
        $this->admin->close();
        parent::tearDown();
    }

    public function testListsTheUserIdentifiers(): void
    {
        self::assertSame(['alpha', 'beta'], $this->source->users());
    }

    public function testReadsTheSets(): void
    {
        self::assertEquals([
            new LegacySet('TST1', 'Extension de test', 'FR'),
            new LegacySet('TST2', 'Autre extension', 'EN'),
        ], $this->source->sets());
    }

    public function testReadsTheCardsWithTheirRaritiesAsAList(): void
    {
        self::assertEquals([
            new LegacyCard('TST1', 'FR001', 'Test Dragon', 'Dragon de Test', ['C', 'SR']),
            new LegacyCard('TST1', 'FR002', 'Test Spell', null, ['R']),
            new LegacyCard('TST2', 'EN001', 'Other Card', null, []),
        ], $this->source->cards());
    }

    public function testReadsTheHoldingsOfTheChosenUserWithAPositiveQuantityOnly(): void
    {
        self::assertEquals([
            new LegacyHolding('TST1', 'FR001', 'C', 3),
            new LegacyHolding('TST1', 'FR002', 'R', 1),
        ], $this->source->holdings('alpha'));
        self::assertEquals([new LegacyHolding('TST2', 'EN001', 'C', 5)], $this->source->holdings('beta'));
    }

    public function testAnUnknownUserHasNoHoldings(): void
    {
        self::assertSame([], $this->source->holdings('nobody'));
    }

    public function testReadsThePrices(): void
    {
        self::assertEquals([
            new LegacyPrice('2026-05-01', 'TST1', 'FR001', 'SR', 1.5, 0.2, 1.25, null, 1.1, 0.95),
            new LegacyPrice('2026-05-02', 'TST1', 'FR002', 'R', null, null, null, null, null, null),
        ], $this->source->prices());
    }

    public function testTheConnectionOfTheSourceRefusesAWrite(): void
    {
        $this->source->users();

        $this->expectException(DriverException::class);
        $this->expectExceptionMessageMatches('/read-only transaction/');

        $this->sourceConnection->executeStatement("INSERT INTO raretes (code, nom, court, ordre) VALUES ('UR', 'Ultra', 'UR', 4)");
    }

    public function testAReadTransactionRefusesAWriteEvenIfTheSessionAllowsIt(): void
    {
        $this->source->users();
        $this->sourceConnection->executeStatement('SET SESSION default_transaction_read_only = off');

        $this->expectException(DriverException::class);
        $this->expectExceptionMessageMatches('/read-only transaction/');

        $this->source->readOnly(static fn (Connection $connection): int|string => $connection->executeStatement(
            "INSERT INTO raretes (code, nom, court, ordre) VALUES ('UR', 'Ultra', 'UR', 4)",
        ));
    }

    private function newConnection(): Connection
    {
        $default = self::getContainer()->get('doctrine.dbal.default_connection');
        $params = $default->getParams();
        unset($params['wrapperClass']);

        return DriverManager::getConnection($params);
    }
}
