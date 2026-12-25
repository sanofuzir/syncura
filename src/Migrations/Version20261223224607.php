<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223224607 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Notifications';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE notification (id INT AUTO_INCREMENT NOT NULL, read_at DATETIME DEFAULT NULL, type VARCHAR(20) NOT NULL, created_at DATETIME NOT NULL, hint VARCHAR(20) DEFAULT NULL, user_id INT NOT NULL, event_id INT NOT NULL, interest_id INT DEFAULT NULL, INDEX IDX_BF5476CAA76ED395E2DA3872 (user_id, read_at), INDEX IDX_BF5476CA8B8E8428 (created_at), INDEX IDX_BF5476CAA76ED395 (user_id), INDEX IDX_BF5476CA71F7E88B (event_id), INDEX IDX_BF5476CA5A95FF89 (interest_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE notification ADD CONSTRAINT FK_BF5476CAA76ED395 FOREIGN KEY (user_id) REFERENCES `user` (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE notification ADD CONSTRAINT FK_BF5476CA71F7E88B FOREIGN KEY (event_id) REFERENCES event (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE notification ADD CONSTRAINT FK_BF5476CA5A95FF89 FOREIGN KEY (interest_id) REFERENCES interest (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE user ADD event_emails TINYINT DEFAULT 1 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE notification DROP FOREIGN KEY FK_BF5476CAA76ED395');
        $this->addSql('ALTER TABLE notification DROP FOREIGN KEY FK_BF5476CA71F7E88B');
        $this->addSql('ALTER TABLE notification DROP FOREIGN KEY FK_BF5476CA5A95FF89');
        $this->addSql('DROP TABLE notification');
        $this->addSql('ALTER TABLE `user` DROP event_emails');
    }
}
