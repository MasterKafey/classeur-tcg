<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261221205935 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Last failed image download of a card, for the daily refresh not to retry a missing image every day.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE catalog_card ADD image_attempted_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE catalog_card DROP image_attempted_at');
    }
}
