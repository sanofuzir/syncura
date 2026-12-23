<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\City;
use App\Repository\CityRepository;
use App\Tests\Support\FunctionalTester;

final class CityCest
{
    public function adminAddsAndOpensACity(FunctionalTester $I): void
    {
        $I->amLoggedInAsAdmin();
        $I->amOnPage('/admin/city/new');
        $city = ['name' => 'Vienna', 'country' => 'AT', 'timezone' => 'Europe/Vienna', 'latitude' => '48.2082', 'longitude' => '16.3738'];
        $this->save($I, ['latitude' => '95'] + $city);
        $I->seeResponseCodeIs(422);
        $I->dontSeeInRepository(City::class);

        $this->save($I, $city);
        $I->seeResponseCodeIsSuccessful();
        $saved = $I->grabEntityFromRepository(City::class, ['name' => 'Vienna']);
        $I->assertEqualsWithDelta(48.2082, $saved->getLatitude(), 0.0001);
        $this->seeOpen($I);

        $id = $saved->getId();
        $I->amOnPage("/admin/city/$id/open");
        $I->submitForm('#admin-action', []);
        $I->see('Vienna is open.');
        $this->seeOpen($I, 'Vienna');

        $I->amOnPage("/admin/city/$id/close");
        $I->submitForm('#admin-action', []);
        $I->see('Vienna is closed.');
        $this->seeOpen($I);
    }

    public function forgottenFieldsAreNotSaved(FunctionalTester $I): void
    {
        $I->amLoggedInAsAdmin();
        $I->amOnPage('/admin/city/new');
        foreach (['country', 'timezone', 'latitude', 'longitude'] as $field) {
            $I->assertSame('', (string) $I->grabValueFrom("[name=\"City[$field]\"]"), $field);
            $I->seeElement("[name=\"City[$field]\"][required]");
        }

        $I->seeElement('#new-City-form[novalidate]'); // or the browser stops the form without our messages
        $this->save($I, ['name' => 'Vienna']);
        $I->seeResponseCodeIs(422);
        foreach (['Choose a country.', 'Choose a time zone.', 'Enter the latitude.', 'Enter the longitude.'] as $message) {
            $I->see($message);
        }
        $I->dontSeeInRepository(City::class);
    }

    public function editShowsTheSavedValues(FunctionalTester $I): void
    {
        $city = $I->haveCity('Ljubljana');
        $I->amLoggedInAsAdmin();
        $I->amOnPage('/admin/city/'.$city->getId().'/edit');
        foreach (['country' => 'SI', 'timezone' => 'Europe/Ljubljana'] as $field => $value) {
            $I->assertSame($value, $I->grabValueFrom("[name=\"City[$field]\"]"));
        }
        $I->assertEqualsWithDelta(46.0569, (float) $I->grabValueFrom('[name="City[latitude]"]'), 0.0001);
        $I->assertEqualsWithDelta(14.5058, (float) $I->grabValueFrom('[name="City[longitude]"]'), 0.0001);
    }

    public function theSameCityOnlyOnce(FunctionalTester $I): void
    {
        $I->haveCity('Ljubljana');
        $I->amLoggedInAsAdmin();
        $I->amOnPage('/admin/city/new');
        $this->save($I, ['name' => 'Ljubljana', 'country' => 'SI', 'timezone' => 'Europe/Ljubljana', 'latitude' => '46', 'longitude' => '14']);
        $I->see('This city is already in the list.');
    }

    public function onlyOpenCitiesCount(FunctionalTester $I): void
    {
        $I->haveCity('Vienna');
        $I->haveCity('Berlin', open: false);
        $I->haveCity('Ljubljana');
        $this->seeOpen($I, 'Ljubljana', 'Vienna');
    }

    /** @param array<string, string> $city */
    private function save(FunctionalTester $I, array $city): void
    {
        $fields = [];
        foreach ($city as $name => $value) {
            $fields["City[$name]"] = $value;
        }
        $I->submitForm('#new-City-form', $fields);
    }

    private function seeOpen(FunctionalTester $I, string ...$names): void
    {
        $open = array_map(static fn (City $city): string => $city->getName(), $I->grabService(CityRepository::class)->findOpen());
        $I->assertSame($names, $open);
    }
}
