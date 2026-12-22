<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222004217 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Trigram indexes (pg_trgm) for the "contains" search of sets: a btree cannot serve LIKE \'%text%\'.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE EXTENSION IF NOT EXISTS pg_trgm');
        $this->addSql('CREATE INDEX idx_catalog_set_name_trgm ON catalog_set USING GIN (name gin_trgm_ops)');
        $this->addSql('CREATE INDEX idx_catalog_set_code_trgm ON catalog_set USING GIN (code gin_trgm_ops)');
        // Same name as the former btree index (which no LIKE could use), so that the mapping needs no change.
        $this->addSql('DROP INDEX idx_catalog_set_search_normalized_name');
        $this->addSql('CREATE INDEX idx_catalog_set_search_normalized_name ON catalog_set_search USING GIN (normalized_name gin_trgm_ops)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_catalog_set_search_normalized_name');
        $this->addSql('CREATE INDEX idx_catalog_set_search_normalized_name ON catalog_set_search (normalized_name)');
        $this->addSql('DROP INDEX idx_catalog_set_code_trgm');
        $this->addSql('DROP INDEX idx_catalog_set_name_trgm');
        // The extension stays: another index may depend on it.
    }
}
