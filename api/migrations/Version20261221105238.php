<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Catalog: an optimistic lock on the proposed card names, so that two concurrent decisions cannot both win.
 * Additive: existing proposals start at version 1.
 */
final class Version20261221105238 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Catalog: optimistic lock on proposed card names';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE catalog_name_correction ADD version INT DEFAULT 1 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE catalog_name_correction DROP version');
    }
}
