<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Catalog: the origin of each set (its game's own source, or Yugipedia for a Yu-Gi-Oh! set added on demand), the
 * region of its cards and the code printed on them when the stored code differs. The origin keeps its default, so
 * that a worker of the previous version, still running during the deployment, inserts sets without knowing it.
 */
final class Version20270101100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Catalog: origin, region and printed code of the sets (sets added on demand from Yugipedia)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE catalog_set ADD origin VARCHAR(16) DEFAULT 'catalog' NOT NULL");
        $this->addSql('ALTER TABLE catalog_set ADD region VARCHAR(8) DEFAULT NULL');
        $this->addSql('ALTER TABLE catalog_set ADD printed_code VARCHAR(12) DEFAULT NULL');
        $this->addSql('CREATE INDEX idx_catalog_set_origin_ref ON catalog_set (game, origin, source_ref)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_catalog_set_origin_ref');
        $this->addSql('ALTER TABLE catalog_set DROP printed_code');
        $this->addSql('ALTER TABLE catalog_set DROP region');
        $this->addSql('ALTER TABLE catalog_set DROP origin');
    }
}
