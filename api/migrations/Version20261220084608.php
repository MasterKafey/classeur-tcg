<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Catalog: what to type in quick entry for a rarity. Additive and nullable: a rarity created on the fly has none.
 * The Yu-Gi-Oh! rarities already stored get their value now instead of waiting for the next synchronisation.
 */
final class Version20261220084608 extends AbstractMigration
{
    private const YUGIOH_HINTS = [
        'C' => 'c', 'R' => 'r', 'SR' => 'super', 'UR' => 'ur', 'EA' => 'extend art', 'UTR' => 'ultimate', 'SCR' => 'sr',
        'GR' => 'ghost', 'PRSR' => 'prism', 'PSCR' => 'platine', 'QCSR' => 'quarter', 'CR' => 'collector',
        'STR' => 'starlight', 'GMR' => 'gmr',
    ];

    public function getDescription(): string
    {
        return 'Catalog: rarity quick_hint';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE catalog_rarity ADD quick_hint VARCHAR(32) DEFAULT NULL');
        foreach (self::YUGIOH_HINTS as $code => $hint) {
            $this->addSql("UPDATE catalog_rarity SET quick_hint = :hint WHERE game = 'yugioh' AND code = :code", ['hint' => $hint, 'code' => $code]);
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE catalog_rarity DROP quick_hint');
    }
}
