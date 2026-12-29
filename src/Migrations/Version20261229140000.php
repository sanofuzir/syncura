<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Adds the Slovenian names that are still missing. Version20261225005107 got its list of interests after it had already run
 * on a developer's database, so that one missed Volunteering. A name that is already there, e.g. from an admin, stays.
 */
final class Version20261229140000 extends AbstractMigration
{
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
    private const CITIES = [
        'Ljubljana' => ['SI', 'Ljubljana'],
        'Vienna' => ['AT', 'Dunaj'],
        'Berlin' => ['DE', 'Berlin'],
        'Zagreb' => ['HR', 'Zagreb'],
    ];
    /** An empty list is saved as [], which has no keys to set. */
    private const SET = "SET translations = JSON_SET(IF(JSON_TYPE(translations) = 'OBJECT', translations, JSON_OBJECT()), '$.sl', :slovenian) WHERE name = :name AND JSON_EXTRACT(translations, '$.sl') IS NULL";

    public function getDescription(): string
    {
        return 'Missing Slovenian names of cities and interests';
    }

    public function up(Schema $schema): void
    {
        foreach (self::INTERESTS as $name => $slovenian) {
            $this->addSql('UPDATE interest '.self::SET, ['name' => $name, 'slovenian' => $slovenian]);
        }
        foreach (self::CITIES as $name => [$country, $slovenian]) {
            $this->addSql('UPDATE city '.self::SET.' AND country = :country', ['name' => $name, 'slovenian' => $slovenian, 'country' => $country]);
        }
    }

    public function down(Schema $schema): void
    {
        // The names stay: nobody can tell any more which of them an admin entered.
    }
}
