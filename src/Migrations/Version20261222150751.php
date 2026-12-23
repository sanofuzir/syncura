<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222150751 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Date of birth';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user ADD date_of_birth DATE NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE `user` DROP date_of_birth');
    }
}
