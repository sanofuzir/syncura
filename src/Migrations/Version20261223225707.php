<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223225707 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Reports, blocks and paused matching';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE report (id INT AUTO_INCREMENT NOT NULL, status VARCHAR(20) NOT NULL, note VARCHAR(2000) DEFAULT NULL, reason VARCHAR(20) NOT NULL, text VARCHAR(2000) DEFAULT NULL, created_at DATETIME NOT NULL, code VARCHAR(6) DEFAULT NULL, reporter_id INT DEFAULT NULL, event_id INT DEFAULT NULL, reported_id INT DEFAULT NULL, INDEX IDX_C42F77847B00651C (status), INDEX IDX_C42F7784E1CFE6F5 (reporter_id), INDEX IDX_C42F778471F7E88B (event_id), INDEX IDX_C42F778494BDEEB6 (reported_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE user_block (id INT AUTO_INCREMENT NOT NULL, created_at DATETIME NOT NULL, blocker_id INT NOT NULL, blocked_id INT NOT NULL, UNIQUE INDEX UNIQ_61D96C7A548D597521FF5136 (blocker_id, blocked_id), INDEX IDX_61D96C7A548D5975 (blocker_id), INDEX IDX_61D96C7A21FF5136 (blocked_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE report ADD CONSTRAINT FK_C42F7784E1CFE6F5 FOREIGN KEY (reporter_id) REFERENCES `user` (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE report ADD CONSTRAINT FK_C42F778471F7E88B FOREIGN KEY (event_id) REFERENCES event (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE report ADD CONSTRAINT FK_C42F778494BDEEB6 FOREIGN KEY (reported_id) REFERENCES `user` (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE user_block ADD CONSTRAINT FK_61D96C7A548D5975 FOREIGN KEY (blocker_id) REFERENCES `user` (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE user_block ADD CONSTRAINT FK_61D96C7A21FF5136 FOREIGN KEY (blocked_id) REFERENCES `user` (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE hidden_match ADD reference VARCHAR(32) DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_A5B211DBAEA34913 ON hidden_match (reference)');
        $this->addSql('ALTER TABLE user ADD matching_paused TINYINT DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE report DROP FOREIGN KEY FK_C42F7784E1CFE6F5');
        $this->addSql('ALTER TABLE report DROP FOREIGN KEY FK_C42F778471F7E88B');
        $this->addSql('ALTER TABLE report DROP FOREIGN KEY FK_C42F778494BDEEB6');
        $this->addSql('ALTER TABLE user_block DROP FOREIGN KEY FK_61D96C7A548D5975');
        $this->addSql('ALTER TABLE user_block DROP FOREIGN KEY FK_61D96C7A21FF5136');
        $this->addSql('DROP TABLE report');
        $this->addSql('DROP TABLE user_block');
        $this->addSql('DROP INDEX UNIQ_A5B211DBAEA34913 ON hidden_match');
        $this->addSql('ALTER TABLE hidden_match DROP reference');
        $this->addSql('ALTER TABLE `user` DROP matching_paused');
    }
}
