<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261221123704 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Cardmarket product identifier of a catalogue card (Magic sets are matched through it).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE catalog_card ADD cardmarket_id INT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE catalog_card DROP cardmarket_id');
    }
}
