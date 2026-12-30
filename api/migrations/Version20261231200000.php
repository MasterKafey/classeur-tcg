<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Catalog: a set search tolerant to accents and to the leading zeros of codes. The normalised names lose their
 * accents and each set gets the key of its code, both as SearchText computes them.
 */
final class Version20261231200000 extends AbstractMigration
{
    /** Lower case, accents, then everything but letters and digits removed (%s is the column). */
    private const NORMALIZED = <<<'SQL'
        regexp_replace(replace(replace(regexp_replace(normalize(lower(%s), NFD), '[\u0300-\u036f]+', '', 'g'), 'œ', 'oe'), 'æ', 'ae'), '[^[:alnum:]]+', '', 'g')
        SQL;

    public function getDescription(): string
    {
        return 'Catalog: accent-insensitive set names and normalised set codes for the search';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE catalog_set_search ADD normalized_code VARCHAR(64) DEFAULT '' NOT NULL");
        $this->addSql(\sprintf(
            "UPDATE catalog_set_search n SET normalized_name = %s, normalized_code = regexp_replace(%s, '(?<!\\d)0+(?=\\d)', '', 'g') FROM catalog_set s WHERE s.id = n.set_id",
            \sprintf(self::NORMALIZED, 's.name'),
            \sprintf(self::NORMALIZED, 's.code'),
        ));
        $this->addSql('ALTER TABLE catalog_set_search ALTER normalized_code DROP DEFAULT');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE catalog_set_search DROP normalized_code');
        $this->addSql("UPDATE catalog_set_search n SET normalized_name = regexp_replace(lower(s.name), '[^[:alnum:]]+', '', 'g') FROM catalog_set s WHERE s.id = n.set_id");
    }
}
