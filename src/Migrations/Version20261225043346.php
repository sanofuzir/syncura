<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261225043346 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Runs of the nightly jobs';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE job_run (id INT AUTO_INCREMENT NOT NULL, done INT NOT NULL, finished_at DATETIME DEFAULT NULL, job VARCHAR(20) NOT NULL, parts INT NOT NULL, started_at DATETIME NOT NULL, INDEX IDX_94A33751FBD8E0F8D46F4E3 (job, started_at), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE job_run');
    }
}
