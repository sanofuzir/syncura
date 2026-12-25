<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223224236 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Attempts to bring a match together';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE attempt (id INT AUTO_INCREMENT NOT NULL, status VARCHAR(20) NOT NULL, sent_at DATETIME DEFAULT NULL, finished_at DATETIME DEFAULT NULL, send_at DATETIME NOT NULL, match_id INT NOT NULL, event_id INT NOT NULL, INDEX IDX_18EC02667B00651CC6FDA417 (status, send_at), INDEX IDX_18EC02662ABEACD6 (match_id), INDEX IDX_18EC026671F7E88B (event_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE attempt ADD CONSTRAINT FK_18EC02662ABEACD6 FOREIGN KEY (match_id) REFERENCES hidden_match (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE attempt ADD CONSTRAINT FK_18EC026671F7E88B FOREIGN KEY (event_id) REFERENCES event (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE hidden_match ADD no_event_since DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE attempt DROP FOREIGN KEY FK_18EC02662ABEACD6');
        $this->addSql('ALTER TABLE attempt DROP FOREIGN KEY FK_18EC026671F7E88B');
        $this->addSql('DROP TABLE attempt');
        $this->addSql('ALTER TABLE hidden_match DROP no_event_since');
    }
}
