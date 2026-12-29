<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261225000614 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'When the person who is going was told that the match is not';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE attempt ADD fell_through_at DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE attempt DROP fell_through_at');
    }
}
