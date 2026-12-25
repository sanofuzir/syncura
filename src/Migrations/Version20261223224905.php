<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223224905 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Answers to events';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE event_answer (id INT AUTO_INCREMENT NOT NULL, going TINYINT NOT NULL, answered_at DATETIME NOT NULL, reminded_at DATETIME DEFAULT NULL, user_id INT NOT NULL, event_id INT NOT NULL, UNIQUE INDEX UNIQ_E8443D77A76ED39571F7E88B (user_id, event_id), INDEX IDX_E8443D77A76ED395 (user_id), INDEX IDX_E8443D7771F7E88B (event_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE event_answer ADD CONSTRAINT FK_E8443D77A76ED395 FOREIGN KEY (user_id) REFERENCES `user` (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE event_answer ADD CONSTRAINT FK_E8443D7771F7E88B FOREIGN KEY (event_id) REFERENCES event (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE event_answer DROP FOREIGN KEY FK_E8443D77A76ED395');
        $this->addSql('ALTER TABLE event_answer DROP FOREIGN KEY FK_E8443D7771F7E88B');
        $this->addSql('DROP TABLE event_answer');
    }
}
