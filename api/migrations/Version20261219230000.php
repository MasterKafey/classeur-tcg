<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Catalog: when a set's status last changed, to recover a set stuck in queued or syncing. Additive: the existing
 * rows get the time of the migration (a set already stuck is then recovered 3 hours later), then the default is
 * dropped since the application always writes the column.
 */
final class Version20261219230000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Catalog: set status_changed_at';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE catalog_set ADD status_changed_at TIMESTAMP(0) WITH TIME ZONE DEFAULT now() NOT NULL');
        $this->addSql('ALTER TABLE catalog_set ALTER status_changed_at DROP DEFAULT');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE catalog_set DROP status_changed_at');
    }
}
