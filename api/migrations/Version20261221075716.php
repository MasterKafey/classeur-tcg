<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Catalog: the card names proposed by users, waiting for an administrator's decision. Additive.
 */
final class Version20261221075716 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Catalog: proposed card names';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE catalog_name_correction (card_id UUID NOT NULL, set_id UUID NOT NULL, language VARCHAR(2) NOT NULL, proposed_name VARCHAR(100) NOT NULL, proposed_by UUID DEFAULT NULL, proposed_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, status VARCHAR(16) NOT NULL, decided_by UUID DEFAULT NULL, decided_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, accepted_name VARCHAR(100) DEFAULT NULL, id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_catalog_name_correction_status ON catalog_name_correction (status, proposed_at)');
        $this->addSql('CREATE INDEX idx_catalog_name_correction_proposer ON catalog_name_correction (proposed_by)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE catalog_name_correction');
    }
}
