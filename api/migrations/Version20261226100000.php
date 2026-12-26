<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261226100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Column "catalog_printing.cardmarket_id": the Cardmarket product of a printing, when it has one apart from its card.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE catalog_printing ADD cardmarket_id INT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE catalog_printing DROP cardmarket_id');
    }
}
