<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223102509 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Available for a match, and the warning before it ends';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user ADD inactivity_warned_at DATETIME DEFAULT NULL');
        $this->addSql('ALTER TABLE user_side ADD available TINYINT NOT NULL, ADD available_since DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE `user` DROP inactivity_warned_at');
        $this->addSql('ALTER TABLE user_side DROP available, DROP available_since');
    }
}
