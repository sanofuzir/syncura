<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223223939 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Events and venues';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE event (id INT AUTO_INCREMENT NOT NULL, title VARCHAR(100) NOT NULL, description VARCHAR(2000) NOT NULL, local_start DATETIME NOT NULL, local_end DATETIME NOT NULL, starts_at DATETIME NOT NULL, ends_at DATETIME NOT NULL, side VARCHAR(10) DEFAULT NULL, ticket_url VARCHAR(500) DEFAULT NULL, status VARCHAR(20) NOT NULL, demo TINYINT NOT NULL, venue_id INT NOT NULL, INDEX IDX_3BAE0AA77B00651C55A0507C (status, starts_at), INDEX IDX_3BAE0AA740A73EBA (venue_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE event_interest (event_id INT NOT NULL, interest_id INT NOT NULL, INDEX IDX_2AD2F3B771F7E88B (event_id), INDEX IDX_2AD2F3B75A95FF89 (interest_id), PRIMARY KEY (event_id, interest_id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE venue (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(100) NOT NULL, address VARCHAR(200) NOT NULL, public TINYINT NOT NULL, city_id INT NOT NULL, INDEX IDX_91911B0D8BAC62AF (city_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE event ADD CONSTRAINT FK_3BAE0AA740A73EBA FOREIGN KEY (venue_id) REFERENCES venue (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE event_interest ADD CONSTRAINT FK_2AD2F3B771F7E88B FOREIGN KEY (event_id) REFERENCES event (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE event_interest ADD CONSTRAINT FK_2AD2F3B75A95FF89 FOREIGN KEY (interest_id) REFERENCES interest (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE venue ADD CONSTRAINT FK_91911B0D8BAC62AF FOREIGN KEY (city_id) REFERENCES city (id) ON DELETE RESTRICT');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE event DROP FOREIGN KEY FK_3BAE0AA740A73EBA');
        $this->addSql('ALTER TABLE event_interest DROP FOREIGN KEY FK_2AD2F3B771F7E88B');
        $this->addSql('ALTER TABLE event_interest DROP FOREIGN KEY FK_2AD2F3B75A95FF89');
        $this->addSql('ALTER TABLE venue DROP FOREIGN KEY FK_91911B0D8BAC62AF');
        $this->addSql('DROP TABLE event');
        $this->addSql('DROP TABLE event_interest');
        $this->addSql('DROP TABLE venue');
    }
}
