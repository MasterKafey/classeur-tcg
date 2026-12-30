<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261231100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Pricing set links per separate edition: column "edition" (\'\' for the main group, which keeps the existing links), primary key (set_id, edition).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE pricing_set_link ADD edition VARCHAR(16) DEFAULT '' NOT NULL");
        $this->addSql('ALTER TABLE pricing_set_link DROP CONSTRAINT pricing_set_link_pkey');
        $this->addSql('ALTER TABLE pricing_set_link ADD PRIMARY KEY (set_id, edition)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM pricing_set_link WHERE edition <> ''");
        $this->addSql('ALTER TABLE pricing_set_link DROP CONSTRAINT pricing_set_link_pkey');
        $this->addSql('ALTER TABLE pricing_set_link ADD PRIMARY KEY (set_id)');
        $this->addSql('ALTER TABLE pricing_set_link DROP edition');
    }
}
