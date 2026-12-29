<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261225001608 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Account settings';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE blocked_email (id INT AUTO_INCREMENT NOT NULL, hash VARCHAR(64) NOT NULL, until DATETIME NOT NULL, UNIQUE INDEX UNIQ_50D33D88D1B862B8 (hash), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE admin_log DROP FOREIGN KEY `FK_F9383BB0A76ED395`');
        $this->addSql('ALTER TABLE admin_log CHANGE user_id user_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE admin_log ADD CONSTRAINT FK_F9383BB0A76ED395 FOREIGN KEY (user_id) REFERENCES `user` (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE consent DROP FOREIGN KEY `FK_63120810A76ED395`');
        $this->addSql('ALTER TABLE consent CHANGE user_id user_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE consent ADD CONSTRAINT FK_63120810A76ED395 FOREIGN KEY (user_id) REFERENCES `user` (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE user ADD new_email VARCHAR(180) DEFAULT NULL, ADD theme VARCHAR(10) DEFAULT \'device\' NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE blocked_email');
        $this->addSql('ALTER TABLE admin_log DROP FOREIGN KEY FK_F9383BB0A76ED395');
        $this->addSql('ALTER TABLE admin_log CHANGE user_id user_id INT NOT NULL');
        $this->addSql('ALTER TABLE admin_log ADD CONSTRAINT `FK_F9383BB0A76ED395` FOREIGN KEY (user_id) REFERENCES user (id) ON UPDATE NO ACTION ON DELETE CASCADE');
        $this->addSql('ALTER TABLE consent DROP FOREIGN KEY FK_63120810A76ED395');
        $this->addSql('ALTER TABLE consent CHANGE user_id user_id INT NOT NULL');
        $this->addSql('ALTER TABLE consent ADD CONSTRAINT `FK_63120810A76ED395` FOREIGN KEY (user_id) REFERENCES user (id) ON UPDATE NO ACTION ON DELETE CASCADE');
        $this->addSql('ALTER TABLE `user` DROP new_email, DROP theme');
    }
}
