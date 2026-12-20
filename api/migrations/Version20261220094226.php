<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Collection: holdings, batches and movements. Additive: three new tables, no existing table is touched.
 * No foreign key: users belong to Identity and printings, cards and sets to Catalog (other contexts), and
 * movements are deleted with their batch by the repository.
 */
final class Version20261220094226 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Collection: holding, batch and movement tables';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE collection_batch (user_id UUID NOT NULL, kind VARCHAR(16) NOT NULL, set_id UUID DEFAULT NULL, client_request_id UUID DEFAULT NULL, created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, undone_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, undo_batch_id UUID DEFAULT NULL, id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_collection_batch_user_created ON collection_batch (user_id, created_at)');
        $this->addSql('CREATE UNIQUE INDEX uniq_collection_batch_user_request ON collection_batch (user_id, client_request_id)');
        $this->addSql('CREATE TABLE collection_holding (user_id UUID NOT NULL, printing_id UUID NOT NULL, language VARCHAR(2) NOT NULL, card_id UUID NOT NULL, set_id UUID NOT NULL, quantity INT NOT NULL, updated_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_collection_holding_user_set ON collection_holding (user_id, set_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_collection_holding_user_printing_language ON collection_holding (user_id, printing_id, language)');
        $this->addSql('CREATE TABLE collection_movement (batch_id UUID NOT NULL, user_id UUID NOT NULL, printing_id UUID NOT NULL, language VARCHAR(2) NOT NULL, requested_delta INT NOT NULL, applied_delta INT NOT NULL, at TIMESTAMP(0) WITH TIME ZONE NOT NULL, id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_collection_movement_batch ON collection_movement (batch_id)');
        $this->addSql('CREATE INDEX idx_collection_movement_user ON collection_movement (user_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE collection_batch');
        $this->addSql('DROP TABLE collection_holding');
        $this->addSql('DROP TABLE collection_movement');
    }
}
