<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223102211 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Search criteria for each side';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE search_criteria (id INT AUTO_INCREMENT NOT NULL, genders JSON NOT NULL, goal VARCHAR(20) DEFAULT NULL, preferences JSON NOT NULL, about JSON NOT NULL, side VARCHAR(10) NOT NULL, min_age INT NOT NULL, max_age INT NOT NULL, user_id INT NOT NULL, UNIQUE INDEX UNIQ_A6483034A76ED39523811BB5 (user_id, side), INDEX IDX_A6483034A76ED395 (user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE search_criteria ADD CONSTRAINT FK_A6483034A76ED395 FOREIGN KEY (user_id) REFERENCES `user` (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE search_criteria DROP FOREIGN KEY FK_A6483034A76ED395');
        $this->addSql('DROP TABLE search_criteria');
    }
}
