<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Pricing: Cardmarket products, mappings, set links, daily prices and per-game state. Additive: five new
 * tables, written with SQL only (no ORM entity, so they are kept out of the schema comparison, see
 * doctrine.yaml). No foreign key: printings and sets belong to Catalog (another context). Amounts are euro
 * cents, NULL when Cardmarket gives nothing.
 */
final class Version20261220120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Pricing: product, mapping, set link, daily price and game state tables';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE pricing_product (game VARCHAR(32) NOT NULL, product_id INT NOT NULL, name VARCHAR(255) NOT NULL, expansion_id INT NOT NULL, PRIMARY KEY (game, product_id))');
        $this->addSql('CREATE INDEX idx_pricing_product_name ON pricing_product (game, name)');
        $this->addSql('CREATE INDEX idx_pricing_product_expansion ON pricing_product (game, expansion_id)');
        $this->addSql('CREATE TABLE pricing_mapping (printing_id UUID NOT NULL, set_id UUID NOT NULL, game VARCHAR(32) NOT NULL, product_id INT NOT NULL, variant VARCHAR(8) NOT NULL, origin VARCHAR(16) NOT NULL, mapped_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, PRIMARY KEY (printing_id))');
        $this->addSql('CREATE INDEX idx_pricing_mapping_set ON pricing_mapping (set_id)');
        $this->addSql('CREATE TABLE pricing_set_link (set_id UUID NOT NULL, expansion_id INT NOT NULL, origin VARCHAR(16) NOT NULL, PRIMARY KEY (set_id))');
        $this->addSql('CREATE TABLE pricing_daily_price (printing_id UUID NOT NULL, date DATE NOT NULL, avg INT DEFAULT NULL, low INT DEFAULT NULL, trend INT DEFAULT NULL, avg1 INT DEFAULT NULL, avg7 INT DEFAULT NULL, avg30 INT DEFAULT NULL, PRIMARY KEY (printing_id, date))');
        $this->addSql('CREATE TABLE pricing_game_state (game VARCHAR(32) NOT NULL, products_loaded_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, PRIMARY KEY (game))');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE pricing_game_state');
        $this->addSql('DROP TABLE pricing_daily_price');
        $this->addSql('DROP TABLE pricing_set_link');
        $this->addSql('DROP TABLE pricing_mapping');
        $this->addSql('DROP TABLE pricing_product');
    }
}
