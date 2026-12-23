<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222151115 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Consent records';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE consent (id INT AUTO_INCREMENT NOT NULL, withdrawn_at DATETIME DEFAULT NULL, type VARCHAR(30) NOT NULL, version VARCHAR(30) NOT NULL, given_at DATETIME NOT NULL, user_id INT NOT NULL, INDEX IDX_63120810A76ED395 (user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE consent ADD CONSTRAINT FK_63120810A76ED395 FOREIGN KEY (user_id) REFERENCES `user` (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE consent DROP FOREIGN KEY FK_63120810A76ED395');
        $this->addSql('DROP TABLE consent');
    }
}
