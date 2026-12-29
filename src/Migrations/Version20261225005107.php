<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261225005107 extends AbstractMigration
{
    /** The interests of the first migration. Others get their names in the admin area. */
    private const INTERESTS = [
        'Hiking' => 'Pohodništvo',
        'Cycling' => 'Kolesarjenje',
        'Running' => 'Tek',
        'Gym' => 'Fitnes',
        'Swimming' => 'Plavanje',
        'Climbing' => 'Plezanje',
        'Dancing' => 'Ples',
        'Yoga' => 'Joga',
        'Live music' => 'Glasba v živo',
        'Theatre' => 'Gledališče',
        'Cinema' => 'Kino',
        'Museums' => 'Muzeji',
        'Reading' => 'Branje',
        'Photography' => 'Fotografija',
        'Cooking' => 'Kuhanje',
        'Eating out' => 'Obiskovanje restavracij',
        'Board games' => 'Družabne igre',
        'Gaming' => 'Videoigre',
        'Travel' => 'Potovanja',
        'Volunteering' => 'Prostovoljstvo',
    ];

    public function getDescription(): string
    {
        return 'Languages: users, consents, names of cities and interests';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE city ADD translations JSON NOT NULL');
        $this->addSql('ALTER TABLE consent ADD locale VARCHAR(5) DEFAULT \'en\' NOT NULL');
        $this->addSql('ALTER TABLE interest ADD translations JSON NOT NULL');
        $this->addSql('ALTER TABLE user ADD locale VARCHAR(5) DEFAULT NULL');
        $this->addSql("UPDATE city SET translations = '[]'");
        $this->addSql("UPDATE interest SET translations = '[]'");
        foreach (self::INTERESTS as $name => $slovenian) {
            $this->addSql('UPDATE interest SET translations = :translations WHERE name = :name', ['translations' => json_encode(['sl' => $slovenian], \JSON_THROW_ON_ERROR), 'name' => $name]);
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE city DROP translations');
        $this->addSql('ALTER TABLE consent DROP locale');
        $this->addSql('ALTER TABLE interest DROP translations');
        $this->addSql('ALTER TABLE `user` DROP locale');
    }
}
