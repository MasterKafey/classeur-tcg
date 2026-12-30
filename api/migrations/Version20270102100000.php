<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Catalog: a list of an on-demand source (Yugipedia) is added once, even by two requests at the same time (partial
 * unique index: the sets of the game's source may share a reference), and the user who added it is recorded.
 * added_by is nullable: a worker of the previous version inserts sets without knowing it.
 */
final class Version20270102100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Catalog: a list of an on-demand source added once; author of the sets added on demand';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("CREATE UNIQUE INDEX uniq_catalog_set_on_demand_ref ON catalog_set (game, origin, source_ref) WHERE (origin <> 'catalog')");
        $this->addSql('ALTER TABLE catalog_set ADD added_by UUID DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE catalog_set DROP added_by');
        $this->addSql('DROP INDEX uniq_catalog_set_on_demand_ref');
    }
}
