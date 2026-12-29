<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261225002559 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Passkeys';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE passkey (id INT AUTO_INCREMENT NOT NULL, hash VARCHAR(64) NOT NULL, credential_id LONGTEXT NOT NULL, public_key LONGTEXT NOT NULL, user_handle VARCHAR(64) NOT NULL, transports JSON NOT NULL, aaguid VARCHAR(36) NOT NULL, counter INT UNSIGNED NOT NULL, backup_eligible TINYINT DEFAULT NULL, backup_status TINYINT DEFAULT NULL, last_used_at DATETIME DEFAULT NULL, name VARCHAR(50) NOT NULL, created_at DATETIME NOT NULL, user_id INT NOT NULL, UNIQUE INDEX UNIQ_85347CD1B862B8 (hash), INDEX IDX_85347CA76ED395 (user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE passkey ADD CONSTRAINT FK_85347CA76ED395 FOREIGN KEY (user_id) REFERENCES `user` (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE passkey DROP FOREIGN KEY FK_85347CA76ED395');
        $this->addSql('DROP TABLE passkey');
    }
}
