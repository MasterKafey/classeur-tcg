<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Catalog: the codes of the sets in other regions (LOB is LDD in French), searchable, and the verified numbering of
 * their early European printings. Empty until app:catalog:sync-regional-codes runs.
 */
final class Version20261231210000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Catalog: regional codes of the sets, their search keys and their regional numbering';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE catalog_set ADD regional_codes JSONB DEFAULT '{}' NOT NULL");
        $this->addSql('ALTER TABLE catalog_set ALTER regional_codes DROP DEFAULT');
        $this->addSql("ALTER TABLE catalog_set_search ADD normalized_aliases VARCHAR(255) DEFAULT '' NOT NULL");
        $this->addSql('ALTER TABLE catalog_set_search ALTER normalized_aliases DROP DEFAULT');
        $this->addSql('CREATE TABLE catalog_set_regional_numbering (set_id UUID NOT NULL, numbering JSONB NOT NULL, PRIMARY KEY (set_id))');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE catalog_set_regional_numbering');
        $this->addSql('ALTER TABLE catalog_set_search DROP normalized_aliases');
        $this->addSql('ALTER TABLE catalog_set DROP regional_codes');
    }
}
