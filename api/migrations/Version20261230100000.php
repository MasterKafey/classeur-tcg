<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261230100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Index "idx_pricing_product_name_key": the normalised product name (DbalMarketProductRepository::KEY_SQL), searched when choosing the Cardmarket expansion of a set.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("CREATE INDEX idx_pricing_product_name_key ON pricing_product (game, (regexp_replace(lower(name), '[^[:alnum:]]+', '', 'g')))");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_pricing_product_name_key');
    }
}
