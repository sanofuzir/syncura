<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\City;
use App\Entity\Interest;
use App\Entity\Profile;
use App\Entity\User;
use App\Enum\ConsentType;
use App\Enum\Gender;
use App\Enum\Side;
use App\Message\CityOpened;
use App\MessageHandler\CityOpenedHandler;
use App\Repository\ProfileRepository;
use App\Tests\Support\FunctionalTester;

final class ProfileCest
{
    public function userFillsInTheProfile(FunctionalTester $I): void
    {
        $city = $I->haveCity();
        $user = $I->haveUser(sides: [Side::Orbit]);
        $I->amLoggedInAs($user);
        $I->amOnPage('/settings/profile');
        $I->see('Not complete', '#profile-state');
        $I->dontSeeElement('[name="profile[gender]"]'); // Orbit never asks for it

        $I->submitForm('main form', ['profile[displayName]' => ' ', 'profile[interests]' => $this->interests($I, 'Hiking')]);
        foreach (['Please enter a name.', 'Please choose a city.', 'Please choose at least one language.', 'Please choose at least 3 interests.'] as $error) {
            $I->see($error);
        }
        $I->dontSeeInRepository(Profile::class);

        $this->save($I, $city, ['profile[bio]' => "<b>Hello</b> <3\r\n<script>alert(1)</script>"]);
        $I->see('Your profile is saved.');
        $I->see('Complete', '#profile-state');
        $profile = $this->profileOf($I, $user);
        $I->assertSame('Ana Marija', $profile->getDisplayName());
        $I->assertSame(['en', 'sl'], $profile->getLanguages());
        $I->assertSame("Hello <3\nalert(1)", $profile->getBio());
        $I->assertCount(3, $profile->getInterests());

        // Save again without a change: still one profile.
        $I->submitForm('main form', []);
        $I->see('Your profile is saved.');
        $I->assertCount(1, $I->grabEntitiesFromRepository(Profile::class));
    }

    public function limitsAreChecked(FunctionalTester $I): void
    {
        $city = $I->haveCity();
        $I->amLoggedInAsUser();
        $I->amOnPage('/settings/profile');
        $all = array_map(static fn (Interest $interest): string => (string) $interest->getId(), $I->grabEntitiesFromRepository(Interest::class));
        $I->assertCount(20, $all);
        $this->save($I, $city, ['profile[interests]' => \array_slice($all, 0, 11), 'profile[bio]' => str_repeat('a', 501)]);
        $I->see('Please choose at most 10 interests.');
        $I->see('too long');
        $this->save($I, $city, ['profile[displayName]' => 'A']);
        $I->see('too short');
        $I->dontSeeInRepository(Profile::class);
    }

    public function genderNeedsSoulmateAndTheConsent(FunctionalTester $I): void
    {
        $city = $I->haveCity();
        $user = $I->haveUser(sides: [Side::Soulmate]);
        $I->amLoggedInAs($user);
        $I->amOnPage('/settings/profile');
        $I->dontSeeElement('[name="profile[gender]"]');
        $I->see('only after you agree', '.alert');
        $this->save($I, $city);
        $I->see('Not complete', '#profile-state');

        $I->haveConsent($user, ConsentType::SensitiveData);
        $I->amOnPage('/settings/profile');
        $I->submitForm('main form', []);
        $I->see('Please choose your gender.');
        $I->submitForm('main form', ['profile[gender]' => 'non_binary']);
        $I->see('Complete', '#profile-state');
        $I->assertSame(Gender::NonBinary, $this->profileOf($I, $user)->getGender());

        // Withdrawing the consent really deletes it. The rest stays.
        $I->amOnPage('/settings/privacy/withdraw');
        $I->submitForm('#withdraw', []);
        $I->assertNull($this->profileOf($I, $user)->getGender());
        $I->assertSame('Ana Marija', $this->profileOf($I, $user)->getDisplayName());
        $I->amOnPage('/settings/profile');
        $I->see('Not complete', '#profile-state');
    }

    public function nobodySeesTheProfileOfAnotherUser(FunctionalTester $I): void
    {
        $profile = $I->haveProfile($I->haveUser('anna@example.com'), $I->haveCity());
        $I->amLoggedInAsUser();
        $I->amOnPage('/settings/profile');
        $I->dontSeeInField('profile[displayName]', 'Anna');
        $id = $profile->getId();
        $I->amOnPage('/settings/profile?id='.$id);
        $I->dontSeeInField('profile[displayName]', 'Anna');
        foreach (["/settings/profile/$id", "/profile/$id"] as $page) {
            $I->amOnPage($page);
            $I->seeResponseCodeIs(404);
        }
    }

    public function closedCityPromisesAnEmail(FunctionalTester $I): void
    {
        $city = $I->haveCity('Berlin', open: false);
        $user = $I->amLoggedInAsUser();
        $I->amOnPage('/settings/profile');
        $I->see('Berlin (not open yet)', 'option');
        $this->save($I, $city);
        $I->see('SynCura isn’t open in Berlin yet.', '.alert-info');

        $id = $city->getId();
        $I->amLoggedInAsAdmin();
        $I->amOnPage("/admin/city/$id/open");
        $I->submitForm('#admin-action', []);
        $handler = $I->grabService(CityOpenedHandler::class);
        $handler(new CityOpened($id));
        $handler(new CityOpened($id)); // a retry sends nothing twice
        $I->assertSame(['SynCura is open in Berlin'], $I->grabQueuedSubjects($user->getEmail()));

        // Closed and opened again: one more email.
        $I->amOnPage("/admin/city/$id/close");
        $I->submitForm('#admin-action', []);
        $handler(new CityOpened($id)); // not open
        $I->assertCount(1, $I->grabQueuedSubjects($user->getEmail()));
        $I->amOnPage("/admin/city/$id/open");
        $I->submitForm('#admin-action', []);
        $I->grabService('doctrine')->getManager()->clear();
        $I->grabService(CityOpenedHandler::class)(new CityOpened($id));
        $I->assertCount(2, $I->grabQueuedSubjects($user->getEmail()));
    }

    public function cityWithUsersCantBeDeleted(FunctionalTester $I): void
    {
        $I->haveCity('Vienna');
        $I->amLoggedInAsAdmin();
        $I->amOnPage('/admin/city');
        $I->seeElement('.action-delete');
        $I->haveProfile($I->haveUser('anna@example.com'), $I->grabEntityFromRepository(City::class, ['name' => 'Vienna']));
        $I->amOnPage('/admin/city');
        $I->see('Vienna', 'table');
        $I->dontSeeElement('.action-delete');
    }

    public function adminManagesInterests(FunctionalTester $I): void
    {
        $I->amLoggedInAsAdmin();
        $I->amOnPage('/admin/interest');
        $I->see('Volunteering', 'table');
        $I->dontSeeElement('.action-delete');
        $id = $I->grabEntityFromRepository(Interest::class, ['name' => 'Gaming'])->getId();
        $I->amOnPage("/admin/interest/$id/edit");
        $I->uncheckOption('Interest[active]');
        $I->submitForm('#edit-Interest-form', []);

        $I->amLoggedInAsUser();
        $I->amOnPage('/settings/profile');
        $I->see('Hiking', '#profile_interests');
        $I->dontSee('Gaming', '#profile_interests');
    }

    /** @param array<string, mixed> $changes */
    private function save(FunctionalTester $I, City $city, array $changes = []): void
    {
        $I->submitForm('main form', $changes + [
            'profile[displayName]' => ' Ana  Marija ',
            'profile[city]' => (string) $city->getId(),
            'profile[languages]' => ['en', 'sl'],
            'profile[interests]' => $this->interests($I, 'Hiking', 'Cooking', 'Travel'),
        ]);
    }

    /** @return list<string> */
    private function interests(FunctionalTester $I, string ...$names): array
    {
        return array_map(static fn (string $name): string => (string) $I->grabEntityFromRepository(Interest::class, ['name' => $name])->getId(), array_values($names));
    }

    private function profileOf(FunctionalTester $I, User $user): Profile
    {
        return $I->grabService(ProfileRepository::class)->findOneFor($I->grabEntityFromRepository(User::class, ['id' => $user->getId()]));
    }
}
