<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223223639 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Hidden matches';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE hidden_match (id INT AUTO_INCREMENT NOT NULL, status VARCHAR(20) NOT NULL, end_reason VARCHAR(20) DEFAULT NULL, closed_at DATETIME DEFAULT NULL, side VARCHAR(10) NOT NULL, score INT NOT NULL, found_at DATETIME NOT NULL, first_id INT NOT NULL, second_id INT NOT NULL, city_id INT NOT NULL, INDEX IDX_A5B211DB23811BB57B00651C (side, status), UNIQUE INDEX UNIQ_A5B211DBE84D625FFF961BCC23811BB5 (first_id, second_id, side), INDEX IDX_A5B211DBE84D625F (first_id), INDEX IDX_A5B211DBFF961BCC (second_id), INDEX IDX_A5B211DB8BAC62AF (city_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE hidden_match ADD CONSTRAINT FK_A5B211DBE84D625F FOREIGN KEY (first_id) REFERENCES `user` (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE hidden_match ADD CONSTRAINT FK_A5B211DBFF961BCC FOREIGN KEY (second_id) REFERENCES `user` (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE hidden_match ADD CONSTRAINT FK_A5B211DB8BAC62AF FOREIGN KEY (city_id) REFERENCES city (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE hidden_match DROP FOREIGN KEY FK_A5B211DBE84D625F');
        $this->addSql('ALTER TABLE hidden_match DROP FOREIGN KEY FK_A5B211DBFF961BCC');
        $this->addSql('ALTER TABLE hidden_match DROP FOREIGN KEY FK_A5B211DB8BAC62AF');
        $this->addSql('DROP TABLE hidden_match');
    }
}
