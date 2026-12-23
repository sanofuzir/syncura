<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223101617 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Soulmate and Orbit: which sides a user uses';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE user_side (id INT AUTO_INCREMENT NOT NULL, enabled TINYINT NOT NULL, side VARCHAR(10) NOT NULL, changed_at DATETIME NOT NULL, user_id INT NOT NULL, UNIQUE INDEX UNIQ_5900577CA76ED39523811BB5 (user_id, side), INDEX IDX_5900577CA76ED395 (user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE user_side ADD CONSTRAINT FK_5900577CA76ED395 FOREIGN KEY (user_id) REFERENCES `user` (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user_side DROP FOREIGN KEY FK_5900577CA76ED395');
        $this->addSql('DROP TABLE user_side');
    }
}
