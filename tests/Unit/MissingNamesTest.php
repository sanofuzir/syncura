<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Entity\City;
use App\Entity\Interest;
use App\Migrations\Version20261229140000;
use App\Tests\Support\UnitTester;
use Codeception\Test\Unit;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\NullLogger;

/** The migration that fills in missing Slovenian names, on databases in the states it can meet. */
final class MissingNamesTest extends Unit
{
    protected UnitTester $tester;

    public function testEveryInterestHasASlovenianNameInAFreshDatabase(): void
    {
        foreach ($this->tester->grabEntitiesFromRepository(Interest::class) as $interest) {
            $this->assertArrayHasKey('sl', $interest->getTranslations(), $interest->getName());
        }
    }

    public function testOnlyMissingNamesAreAdded(): void
    {
        foreach (['Volunteering' => [], 'Hiking' => ['sl' => 'Hoja v hribe'], 'Yoga' => ['de' => 'Joga (de)']] as $name => $translations) {
            $this->tester->grabEntityFromRepository(Interest::class, ['name' => $name])->setTranslations($translations);
        }
        $cities = [];
        foreach (['Vienna' => ['AT', []], 'Berlin' => ['DE', ['sl' => 'Berlin (admin)']], 'Paris' => ['FR', []]] as $name => [$country, $translations]) {
            $cities[$name] = new City($name, $country, 'Europe/Paris', 48.2, 16.4);
            $cities[$name]->setTranslations($translations);
            $this->tester->haveInRepository($cities[$name]);
        }
        $entityManager = $this->tester->grabService(EntityManagerInterface::class);
        $entityManager->flush();

        $connection = $this->tester->grabService(Connection::class);
        for ($run = 1; $run <= 2; ++$run) {
            $migration = new Version20261229140000($connection, new NullLogger());
            $migration->up(new Schema());
            foreach ($migration->getSql() as $query) {
                $connection->executeStatement($query->getStatement(), $query->getParameters(), $query->getTypes());
            }
        }
        $entityManager->clear();

        foreach (['Volunteering' => ['sl' => 'Prostovoljstvo'], 'Hiking' => ['sl' => 'Hoja v hribe'], 'Yoga' => ['de' => 'Joga (de)', 'sl' => 'Joga']] as $name => $translations) {
            $this->assertEquals($translations, $this->tester->grabEntityFromRepository(Interest::class, ['name' => $name])->getTranslations());
        }
        foreach (['Vienna' => ['sl' => 'Dunaj'], 'Berlin' => ['sl' => 'Berlin (admin)'], 'Paris' => []] as $name => $translations) {
            $this->assertEquals($translations, $this->tester->grabEntityFromRepository(City::class, ['name' => $name])->getTranslations());
        }
    }
}
