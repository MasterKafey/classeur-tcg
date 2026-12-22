<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Collection context: the sets a user follows. No foreign keys: user_id belongs to Identity, set_id to Catalog.
 */
final class Version20261219212658 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Collection: followed sets';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE collection_followed_set (followed_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, user_id UUID NOT NULL, set_id UUID NOT NULL, PRIMARY KEY (user_id, set_id))');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE collection_followed_set');
    }
}
