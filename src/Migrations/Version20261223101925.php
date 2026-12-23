<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223101925 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'User profile and the list of interests';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE interest (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(50) NOT NULL, active TINYINT NOT NULL, UNIQUE INDEX UNIQ_6C3E1A675E237E06 (name), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE profile (id INT AUTO_INCREMENT NOT NULL, display_name VARCHAR(30) NOT NULL, waiting_for_city TINYINT NOT NULL, gender VARCHAR(20) DEFAULT NULL, languages JSON NOT NULL, bio VARCHAR(500) DEFAULT NULL, city_id INT NOT NULL, user_id INT NOT NULL, UNIQUE INDEX UNIQ_8157AA0FA76ED395 (user_id), INDEX IDX_8157AA0F8BAC62AF (city_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE profile_interest (profile_id INT NOT NULL, interest_id INT NOT NULL, INDEX IDX_95547BD6CCFA12B8 (profile_id), INDEX IDX_95547BD65A95FF89 (interest_id), PRIMARY KEY (profile_id, interest_id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE profile ADD CONSTRAINT FK_8157AA0F8BAC62AF FOREIGN KEY (city_id) REFERENCES city (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE profile ADD CONSTRAINT FK_8157AA0FA76ED395 FOREIGN KEY (user_id) REFERENCES `user` (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE profile_interest ADD CONSTRAINT FK_95547BD6CCFA12B8 FOREIGN KEY (profile_id) REFERENCES profile (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE profile_interest ADD CONSTRAINT FK_95547BD65A95FF89 FOREIGN KEY (interest_id) REFERENCES interest (id) ON DELETE CASCADE');
        // The starting list; admins manage it afterwards.
        $this->addSql("INSERT INTO interest (name, active) VALUES ('Hiking', 1), ('Cycling', 1), ('Running', 1), ('Gym', 1), ('Swimming', 1), ('Climbing', 1), ('Dancing', 1), ('Yoga', 1), ('Live music', 1), ('Theatre', 1), ('Cinema', 1), ('Museums', 1), ('Reading', 1), ('Photography', 1), ('Cooking', 1), ('Eating out', 1), ('Board games', 1), ('Gaming', 1), ('Travel', 1), ('Volunteering', 1)");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE profile DROP FOREIGN KEY FK_8157AA0F8BAC62AF');
        $this->addSql('ALTER TABLE profile DROP FOREIGN KEY FK_8157AA0FA76ED395');
        $this->addSql('ALTER TABLE profile_interest DROP FOREIGN KEY FK_95547BD6CCFA12B8');
        $this->addSql('ALTER TABLE profile_interest DROP FOREIGN KEY FK_95547BD65A95FF89');
        $this->addSql('DROP TABLE interest');
        $this->addSql('DROP TABLE profile');
        $this->addSql('DROP TABLE profile_interest');
    }
}
