<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Catalog: the names validated by hand on a card (language -> name), which a synchronisation never replaces.
 * Additive: existing cards get an empty object.
 */
final class Version20261220223019 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Catalog: validated names of the cards';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE catalog_card ADD validated_names JSON DEFAULT \'{}\' NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE catalog_card DROP validated_names');
    }
}
