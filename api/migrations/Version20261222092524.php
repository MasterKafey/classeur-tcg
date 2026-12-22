<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222092524 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Table "cache_items" of the DBAL cache adapter (pool cache.rate_limiter): limiter state shared by all the instances.';
    }

    public function up(Schema $schema): void
    {
        // Schema of Symfony's DoctrineDbalAdapter, which DoctrineBundle also adds to the compared schema: no future diff drops it.
        $this->addSql('CREATE TABLE cache_items (item_id VARCHAR(255) NOT NULL, item_data BYTEA NOT NULL, item_lifetime INT DEFAULT NULL, item_time INT NOT NULL, PRIMARY KEY (item_id))');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE cache_items');
    }
}
