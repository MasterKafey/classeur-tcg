<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Identity\Domain\Handle;
use App\Identity\Domain\HandleSuggester;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Columns "identity_user.handle" (unique, filled from the display name of the existing accounts) and "identity_user.profile_public" (false).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE identity_user ADD handle VARCHAR(30)');
        $this->addSql('ALTER TABLE identity_user ADD profile_public BOOLEAN DEFAULT false NOT NULL');

        // Same rule as registration (HandleSuggester): the oldest account keeps the base, the next ones get
        // "-2", "-3"... The rows are read now, before the queued statements run: only existing columns are read.
        $taken = [];
        $accounts = $this->connection->fetchAllAssociative('SELECT id, display_name FROM identity_user ORDER BY created_at ASC, id ASC');
        foreach ($accounts as $account) {
            $base = HandleSuggester::base((string) $account['display_name']);
            $rank = 1;
            while (isset($taken[HandleSuggester::candidate($base, $rank)])) {
                ++$rank;
            }
            $handle = HandleSuggester::candidate($base, $rank);
            $taken[$handle] = true;
            $this->addSql('UPDATE identity_user SET handle = :handle WHERE id = :id', [
                'handle' => Handle::fromString($handle)->toString(),
                'id' => $account['id'],
            ]);
        }

        $this->addSql('ALTER TABLE identity_user ALTER handle SET NOT NULL');
        $this->addSql('CREATE UNIQUE INDEX uniq_identity_user_handle ON identity_user (handle)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX uniq_identity_user_handle');
        $this->addSql('ALTER TABLE identity_user DROP handle');
        $this->addSql('ALTER TABLE identity_user DROP profile_public');
    }
}
