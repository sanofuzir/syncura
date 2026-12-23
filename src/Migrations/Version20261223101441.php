<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223101441 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Verification of users: result and reference of each try';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE verification (id INT AUTO_INCREMENT NOT NULL, status VARCHAR(20) NOT NULL, finished_at DATETIME DEFAULT NULL, valid_until DATETIME DEFAULT NULL, counts TINYINT NOT NULL, reference VARCHAR(40) NOT NULL, started_at DATETIME NOT NULL, user_id INT NOT NULL, UNIQUE INDEX UNIQ_5AF1C50BAEA34913 (reference), INDEX IDX_5AF1C50BA76ED395 (user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE verification ADD CONSTRAINT FK_5AF1C50BA76ED395 FOREIGN KEY (user_id) REFERENCES `user` (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE verification DROP FOREIGN KEY FK_5AF1C50BA76ED395');
        $this->addSql('DROP TABLE verification');
    }
}
