<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Catalog context: sets, cards, printings, rarities, set demand and the normalised set names used by the search.
 * No foreign keys: the ORM mapping holds plain columns (cards are saved with their printings by the repository),
 * and catalog_set_demand.user_id belongs to the Identity context.
 */
final class Version20261219184525 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Catalog: sets, cards, printings, rarities, set demand and search names';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE catalog_card (set_id UUID NOT NULL, number VARCHAR(16) NOT NULL, names JSONB NOT NULL, attributes JSONB NOT NULL, source_card_id VARCHAR(64) NOT NULL, image_key VARCHAR(64) DEFAULT NULL, id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_catalog_card_set_number ON catalog_card (set_id, number)');
        $this->addSql('CREATE TABLE catalog_printing (card_id UUID NOT NULL, rarity VARCHAR(48) NOT NULL, finish VARCHAR(16) NOT NULL, id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_catalog_printing_card_rarity_finish ON catalog_printing (card_id, rarity, finish)');
        $this->addSql('CREATE TABLE catalog_rarity (label VARCHAR(80) NOT NULL, short_label VARCHAR(16) NOT NULL, sort_order INT NOT NULL, prestige BOOLEAN NOT NULL, quick_aliases TEXT NOT NULL, ebay_keyword VARCHAR(80) NOT NULL, game VARCHAR(20) NOT NULL, code VARCHAR(48) NOT NULL, PRIMARY KEY (game, code))');
        $this->addSql('CREATE TABLE catalog_set (game VARCHAR(20) NOT NULL, code VARCHAR(12) NOT NULL, name VARCHAR(255) NOT NULL, release_date DATE DEFAULT NULL, declared_card_count INT NOT NULL, source_ref VARCHAR(255) NOT NULL, status VARCHAR(16) NOT NULL, content_synced_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, sync_error VARCHAR(32) DEFAULT NULL, enabled_by_admin BOOLEAN NOT NULL, id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_catalog_set_game_release ON catalog_set (game, release_date)');
        $this->addSql('CREATE INDEX idx_catalog_set_status ON catalog_set (status)');
        $this->addSql('CREATE UNIQUE INDEX uniq_catalog_set_game_code ON catalog_set (game, code)');
        $this->addSql('CREATE TABLE catalog_set_demand (user_id UUID NOT NULL, set_id UUID NOT NULL, PRIMARY KEY (user_id, set_id))');
        $this->addSql('CREATE INDEX idx_catalog_set_demand_set ON catalog_set_demand (set_id)');
        $this->addSql('CREATE TABLE catalog_set_search (normalized_name VARCHAR(255) NOT NULL, set_id UUID NOT NULL, PRIMARY KEY (set_id))');
        $this->addSql('CREATE INDEX idx_catalog_set_search_normalized_name ON catalog_set_search (normalized_name)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE catalog_card');
        $this->addSql('DROP TABLE catalog_printing');
        $this->addSql('DROP TABLE catalog_rarity');
        $this->addSql('DROP TABLE catalog_set');
        $this->addSql('DROP TABLE catalog_set_demand');
        $this->addSql('DROP TABLE catalog_set_search');
    }
}
