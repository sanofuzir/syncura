<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223225229 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Codes to confirm a match';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE event ADD asked_at DATETIME DEFAULT NULL');
        $this->addSql('ALTER TABLE event_answer ADD code VARCHAR(6) DEFAULT NULL, ADD met_codes JSON NOT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_E8443D7771F7E88B77153098 ON event_answer (event_id, code)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE event DROP asked_at');
        $this->addSql('DROP INDEX UNIQ_E8443D7771F7E88B77153098 ON event_answer');
        $this->addSql('ALTER TABLE event_answer DROP code, DROP met_codes');
    }
}
