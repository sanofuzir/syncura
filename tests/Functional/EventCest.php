<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\City;
use App\Entity\Event;
use App\Entity\Interest;
use App\Entity\Venue;
use App\Enum\EventStatus;
use App\Enum\Side;
use App\Tests\Support\FunctionalTester;

final class EventCest
{
    public function listShowsOnlyComingEventsOfTheUser(FunctionalTester $I): void
    {
        $I->haveReadyUser(Side::Orbit); // makes Ljubljana
        $user = $I->haveUser('unverified@example.com', sides: [Side::Orbit]);
        $I->haveProfile($user, $I->haveVenue($this->ljubljana($I))->getCity(), gender: null);
        $shown = [
            $I->haveEvent('Later', '+9 days 10:00', Side::Orbit)->getTitle(),
            $I->haveEvent('Sooner', '+2 days 10:00')->getTitle(),
        ];
        $I->haveEvent('Soulmate only', side: Side::Soulmate);
        $I->haveEvent('Draft', status: EventStatus::Draft);
        $I->haveEvent('Cancelled', status: EventStatus::Cancelled);
        $I->haveEvent('Already started', '-10 minutes');
        $I->haveEvent('In Vienna', city: $I->haveCity('Vienna'));

        $I->amLoggedInAs($user);
        $I->amOnPage('/');
        $I->click('Events', 'header');
        $I->see('Events in Ljubljana', 'h1');
        $I->assertSame(array_reverse($shown), $I->grabMultiple('[data-event] h2'), 'the earliest first');
    }

    public function eventPage(FunctionalTester $I): void
    {
        $user = $I->haveReadyUser(Side::Orbit);
        $event = $I->haveEvent('Concert', '2030-07-01 19:00', interests: ['Live music']);
        $event->setDescription('<b>Bring</b> friends.');
        $event->setTicketUrl('https://tickets.example.com/1');
        $I->flushToDatabase();
        $I->amLoggedInAs($user);
        $I->amOnPage('/events');
        $I->click('Concert');
        $I->see('Monday, 1 July 2030, 19:00–20:00');
        $I->see('Town hall, Main street 1, Ljubljana');
        $I->see('<b>Bring</b> friends.');
        $I->see('Live music');
        $I->seeElement('a[href="https://tickets.example.com/1"][rel~="noopener"]');
        $I->assertSame('2030-07-01 17:00', $event->getStartsAt()->format('Y-m-d H:i'), 'summer time in Ljubljana');
    }

    public function otherEventsCantBeOpened(FunctionalTester $I): void
    {
        $user = $I->haveReadyUser(Side::Orbit);
        $hidden = [
            $I->haveEvent(side: Side::Soulmate)->getId(),
            $I->haveEvent(status: EventStatus::Draft)->getId(),
            $I->haveEvent(city: $I->haveCity('Vienna'))->getId(),
        ];
        $cancelled = $I->haveEvent(status: EventStatus::Cancelled)->getId();
        $I->amLoggedInAs($user);
        foreach ($hidden as $id) {
            $I->amOnPage("/events/$id");
            $I->seeResponseCodeIs(404);
        }
        $I->amOnPage("/events/$cancelled");
        $I->see('This event is cancelled.');
    }

    public function guestsHaveToLogIn(FunctionalTester $I): void
    {
        $id = $I->haveEvent()->getId();
        foreach (['/events', "/events/$id"] as $page) {
            $I->amOnPage($page);
            $I->seeCurrentRouteIs('app_login');
        }
    }

    public function withoutACityThereIsAHint(FunctionalTester $I): void
    {
        $I->amLoggedInAs($I->haveUser(sides: [Side::Orbit]));
        $I->amOnPage('/events');
        $I->see('Choose your city first');
    }

    public function adminAddsAndPublishesAnEvent(FunctionalTester $I): void
    {
        $city = $I->haveCity('London');
        $city->setTimezone('Europe/London');
        $venue = $I->haveVenue($city);
        $home = $I->haveVenue($city, 'My flat', public: false);
        $I->amLoggedInAsAdmin();
        $I->amOnPage('/admin/event/new');
        $I->dontSee('My flat');
        $this->save($I, 'new-Event-form', []);
        $I->seeResponseCodeIs(422);
        foreach (['Enter a title.', 'Enter a description.', 'Choose a venue.', 'Enter the start.', 'Enter the end.'] as $message) {
            $I->see($message);
        }
        $valid = ['title' => 'Picnic', 'description' => 'In the park', 'venue' => (string) $venue->getId(), 'localStart' => '2030-01-05T12:00', 'localEnd' => '2030-01-05T14:00'];
        $this->save($I, 'new-Event-form', ['localEnd' => '2030-01-05T12:00', 'ticketUrl' => 'http://example.com'] + $valid);
        $I->see('The end has to be after the start.');
        $I->see('Enter an address that starts with https://');
        $I->dontSeeInRepository(Event::class);

        $interest = $I->grabEntityFromRepository(Interest::class, ['name' => 'Hiking']);
        $this->save($I, 'new-Event-form', ['ticketUrl' => '', 'interests' => [(string) $interest->getId()]] + $valid);
        $event = $I->grabEntityFromRepository(Event::class, ['title' => 'Picnic']);
        $id = $event->getId();
        $I->assertTrue($event->isDraft());
        $I->assertNull($event->getSide());
        $I->assertSame(['Hiking'], $event->getInterests()->map(static fn (Interest $i): string => $i->getName())->toArray());
        $I->assertSame('2030-01-05 12:00', $event->getStartsAt()->format('Y-m-d H:i'), 'London, not Ljubljana');

        $I->amOnPage("/admin/event/$id/cancel");
        $I->seeResponseCodeIs(404);
        $I->amOnPage("/admin/event/$id/publish");
        $I->submitForm('#admin-action', []);
        $I->see('Picnic: published.');
        $I->assertTrue($this->reload($I, $id)->isPublished());

        // Editing keeps the times as entered; a published event stays in its city.
        $other = $I->haveVenue($I->haveCity('Vienna'), 'Prater');
        $I->amOnPage("/admin/event/$id/edit");
        $I->assertSame('2030-01-05T12:00', substr((string) $I->grabValueFrom('[name="Event[localStart]"]'), 0, 16));
        $I->dontSeeElement('[name="Event[venue]"] option[value="'.$other->getId().'"]');

        $I->amOnPage("/admin/event/$id/cancel");
        $I->see('Back', '#admin-action a');
        $I->submitForm('#admin-action', []);
        $I->assertTrue($this->reload($I, $id)->isCancelled());
        foreach (['edit', 'publish', 'cancel'] as $page) {
            $I->amOnPage("/admin/event/$id/$page");
            $I->seeResponseCodeIsClientError();
        }
        $I->assertNotNull($home->getId());
    }

    public function showHasTheNamesOfTheInterests(FunctionalTester $I): void
    {
        $event = $I->haveEvent('Concert', '2030-07-01 19:00', interests: ['Live music', 'Hiking']);
        $event->addInterest($odd = new Interest('<b>Odd</b>'));
        $I->haveInRepository($odd);
        $none = $I->haveEvent('Nothing special', '2030-07-02 19:00');
        $I->flushToDatabase();
        $I->amLoggedInAsAdmin();
        $I->amOnPage('/admin/event/'.$event->getId());
        $I->see('Live music');
        $I->see('Hiking');
        $I->see('<b>Odd</b>'); // as text
        $I->amOnPage('/admin/event/'.$none->getId());
        $I->dontSee('Null');
    }

    public function onlyPublicPlaces(FunctionalTester $I): void
    {
        $event = $I->haveEvent(status: EventStatus::Draft);
        $event->setVenue($I->haveVenue($event->getCity(), 'My flat', public: false));
        $errors = $I->grabService('validator')->validate($event);
        $I->assertCount(1, $errors);
        $I->assertSame('venue', $errors[0]->getPropertyPath());
    }

    public function aUsedVenueCantMove(FunctionalTester $I): void
    {
        $venue = $I->haveEvent()->getVenue();
        $I->amLoggedInAsAdmin();
        $I->amOnPage('/admin/venue/'.$venue->getId().'/edit');
        $I->seeElement('[name="Venue[city]"][disabled]');
        $I->seeElement('[name="Venue[public]"][disabled]');
        $I->amOnPage('/admin/venue');
        $I->dontSeeElement('.action-delete');
        $I->amOnPage('/admin/venue/new');
        $I->submitForm('#new-Venue-form', ['Venue[name]' => 'Library', 'Venue[address]' => 'Book street 1', 'Venue[city]' => (string) $venue->getCity()->getId(), 'Venue[public]' => '1']);
        $I->assertTrue($I->grabEntityFromRepository(Venue::class, ['name' => 'Library'])->isPublic());
    }

    private function ljubljana(FunctionalTester $I): City
    {
        return $I->grabEntityFromRepository(City::class, ['name' => 'Ljubljana']);
    }

    private function reload(FunctionalTester $I, int $id): Event
    {
        return $I->grabEntityFromRepository(Event::class, ['id' => $id]);
    }

    /** @param array<string, string|list<string>> $values */
    private function save(FunctionalTester $I, string $form, array $values): void
    {
        $fields = [];
        foreach ($values as $name => $value) {
            $fields["Event[$name]"] = $value;
        }
        $I->submitForm("#$form", $fields);
    }
}
