<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261225004305 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Data retention: past pairs and closing time of reports';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE past_pair (id INT AUTO_INCREMENT NOT NULL, side VARCHAR(10) NOT NULL, first_id INT NOT NULL, second_id INT NOT NULL, UNIQUE INDEX UNIQ_D5856B50E84D625FFF961BCC23811BB5 (first_id, second_id, side), INDEX IDX_D5856B50E84D625F (first_id), INDEX IDX_D5856B50FF961BCC (second_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE past_pair ADD CONSTRAINT FK_D5856B50E84D625F FOREIGN KEY (first_id) REFERENCES `user` (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE past_pair ADD CONSTRAINT FK_D5856B50FF961BCC FOREIGN KEY (second_id) REFERENCES `user` (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE report ADD closed_at DATETIME DEFAULT NULL');
        $this->addSql('UPDATE report SET closed_at = UTC_TIMESTAMP() WHERE status = \'closed\''); // closed before we noted when
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE past_pair DROP FOREIGN KEY FK_D5856B50E84D625F');
        $this->addSql('ALTER TABLE past_pair DROP FOREIGN KEY FK_D5856B50FF961BCC');
        $this->addSql('DROP TABLE past_pair');
        $this->addSql('ALTER TABLE report DROP closed_at');
    }
}
