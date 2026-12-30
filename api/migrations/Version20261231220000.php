<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Catalog: the numbering rules each set content was merged with (1 before the European numbers of Yu-Gi-Oh! were
 * kept apart: the quick entry does not trust the regional numberings on such a content). The new columns keep a
 * default, so that a worker of the previous version, still running during the deployment, inserts sets and search
 * rows without knowing them.
 */
final class Version20261231220000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Catalog: numbering version of each set content, defaults kept on the new set columns';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE catalog_set ADD content_numbering SMALLINT DEFAULT 1 NOT NULL');
        $this->addSql("ALTER TABLE catalog_set ALTER regional_codes SET DEFAULT '{}'");
        $this->addSql("ALTER TABLE catalog_set_search ALTER normalized_aliases SET DEFAULT ''");
        $this->addSql("ALTER TABLE catalog_set_search ALTER normalized_code SET DEFAULT ''");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE catalog_set_search ALTER normalized_code DROP DEFAULT');
        $this->addSql('ALTER TABLE catalog_set DROP content_numbering');
    }
}
