<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222151319 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Admin log';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE admin_log (id INT AUTO_INCREMENT NOT NULL, action VARCHAR(30) NOT NULL, created_at DATETIME NOT NULL, reason VARCHAR(500) DEFAULT NULL, user_id INT NOT NULL, admin_id INT DEFAULT NULL, INDEX IDX_F9383BB0A76ED395 (user_id), INDEX IDX_F9383BB0642B8210 (admin_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE admin_log ADD CONSTRAINT FK_F9383BB0A76ED395 FOREIGN KEY (user_id) REFERENCES `user` (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE admin_log ADD CONSTRAINT FK_F9383BB0642B8210 FOREIGN KEY (admin_id) REFERENCES `user` (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE admin_log DROP FOREIGN KEY FK_F9383BB0A76ED395');
        $this->addSql('ALTER TABLE admin_log DROP FOREIGN KEY FK_F9383BB0642B8210');
        $this->addSql('DROP TABLE admin_log');
    }
}
