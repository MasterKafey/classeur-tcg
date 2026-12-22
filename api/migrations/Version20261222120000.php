<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Table "catalog_printing_image": the image of each printing and the date of its last failed attempt.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE catalog_printing_image (printing_id UUID NOT NULL, image_key VARCHAR(64) DEFAULT NULL, attempted_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, PRIMARY KEY (printing_id))');
        $this->addSql('ALTER TABLE catalog_printing_image ADD CONSTRAINT fk_catalog_printing_image_printing FOREIGN KEY (printing_id) REFERENCES catalog_printing (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE catalog_printing_image');
    }
}
