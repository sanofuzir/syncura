<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Challenges, who got which, and the two settings';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE challenge (id INT AUTO_INCREMENT NOT NULL, text VARCHAR(300) NOT NULL, type VARCHAR(10) NOT NULL, difficulty SMALLINT NOT NULL, stage SMALLINT NOT NULL, side VARCHAR(10) DEFAULT NULL, active TINYINT NOT NULL, import_key VARCHAR(30) DEFAULT NULL, translations JSON NOT NULL, UNIQUE INDEX UNIQ_D70989511EFD0B29 (import_key), INDEX IDX_D7098951C27C9369BB6B6FEF (stage, difficulty), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE challenge_suggestion (id INT AUTO_INCREMENT NOT NULL, stage SMALLINT NOT NULL, answer VARCHAR(10) DEFAULT NULL, answered_at DATETIME DEFAULT NULL, swaps SMALLINT NOT NULL, created_at DATETIME NOT NULL, user_id INT NOT NULL, challenge_id INT NOT NULL, event_id INT NOT NULL, match_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_BD90EA12A76ED39598A21AC6 (user_id, challenge_id), INDEX IDX_BD90EA12A76ED395 (user_id), INDEX IDX_BD90EA1298A21AC6 (challenge_id), INDEX IDX_BD90EA1271F7E88B (event_id), INDEX IDX_BD90EA122ABEACD6 (match_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE challenge_suggestion ADD CONSTRAINT FK_BD90EA12A76ED395 FOREIGN KEY (user_id) REFERENCES `user` (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE challenge_suggestion ADD CONSTRAINT FK_BD90EA1298A21AC6 FOREIGN KEY (challenge_id) REFERENCES challenge (id)');
        $this->addSql('ALTER TABLE challenge_suggestion ADD CONSTRAINT FK_BD90EA1271F7E88B FOREIGN KEY (event_id) REFERENCES event (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE challenge_suggestion ADD CONSTRAINT FK_BD90EA122ABEACD6 FOREIGN KEY (match_id) REFERENCES hidden_match (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE user ADD challenges TINYINT DEFAULT 1 NOT NULL, ADD harder_challenges TINYINT DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE challenge_suggestion DROP FOREIGN KEY FK_BD90EA12A76ED395');
        $this->addSql('ALTER TABLE challenge_suggestion DROP FOREIGN KEY FK_BD90EA1298A21AC6');
        $this->addSql('ALTER TABLE challenge_suggestion DROP FOREIGN KEY FK_BD90EA1271F7E88B');
        $this->addSql('ALTER TABLE challenge_suggestion DROP FOREIGN KEY FK_BD90EA122ABEACD6');
        $this->addSql('DROP TABLE challenge');
        $this->addSql('DROP TABLE challenge_suggestion');
        $this->addSql('ALTER TABLE `user` DROP challenges, DROP harder_challenges');
    }
}
