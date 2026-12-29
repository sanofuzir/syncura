<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** The import never changes a challenge that is there, so its better wording comes here. A text an admin changed stays. */
final class Version20261229180000 extends AbstractMigration
{
    private const OLD = 'Zaigrajta igro, ki jo eden pozna, drugi pa ne.';
    private const NEW = 'Odigrajta igro, ki jo eden pozna, drugi pa ne.';
    private const SQL = "UPDATE challenge SET translations = JSON_SET(translations, '$.sl', :new) WHERE import_key = 'after-dare-2-orbit' AND JSON_UNQUOTE(JSON_EXTRACT(translations, '$.sl')) = :old";

    public function getDescription(): string
    {
        return 'Better Slovenian wording of one challenge';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(self::SQL, ['old' => self::OLD, 'new' => self::NEW]);
    }

    public function down(Schema $schema): void
    {
        $this->addSql(self::SQL, ['old' => self::NEW, 'new' => self::OLD]);
    }
}
