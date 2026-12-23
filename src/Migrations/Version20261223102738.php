<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223102738 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Mark made-up users of the local demo data';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user ADD demo TINYINT NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE `user` DROP demo');
    }
}
