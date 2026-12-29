<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Attempt;
use App\Entity\Event;
use App\Entity\HiddenMatch;
use App\Entity\Notification;
use App\Entity\User;
use App\Enum\AttemptStatus;
use App\Enum\MatchStatus;
use App\Enum\NotificationType;
use App\Enum\Side;
use App\Event\EventAnswers;
use App\Event\EventManager;
use App\Notification\Notifier;
use App\Suggestion\AttemptManager;
use App\Suggestion\SuggestionTasks;
use App\Tests\Support\FunctionalTester;

/** a@example.com and b@example.com are a hidden match and got the same event. */
final class FallenThroughCest
{
    private const TEXT = 'Your match for this event has fallen through. You’re still welcome to go, and we’ll keep looking for you.';

    public function personWhoIsGoingIsToldAfterAnHour(FunctionalTester $I): void
    {
        $this->haveSuggestion($I);
        $this->answer($I, 'a', true);
        $this->at($I, '12:00');
        $this->answer($I, 'b', false);
        $this->at($I, '12:59');
        $this->assertTold($I, a: 0);
        $this->at($I, '13:00');
        $this->assertTold($I, a: 1);
        $this->at($I, '18:00');
        $this->assertTold($I, a: 1);

        $email = (string) array_values(array_filter($I->grabQueuedEmails('a@example.com'), static fn ($email): bool => str_contains((string) $email->getTextBody(), 'fallen through')))[0]->getTextBody();
        $I->assertStringContainsString(self::TEXT, preg_replace('/\s+/', ' ', $email));
        $this->assertSaysNothingMore($I, $email);

        $id = $this->event($I)->getId();
        $I->amLoggedInAs($this->user($I, 'a'));
        foreach (["/events/$id" => '#fallen-through', '/dashboard' => '#events [data-fallen-through]', '/notifications' => '[data-notification]'] as $page => $place) {
            $I->amOnPage($page);
            $I->see(self::TEXT, $place);
            $this->assertSaysNothingMore($I, $I->grabTextFrom('main'));
        }
        $I->amOnPage('/dashboard');
        $I->assertSame(1, substr_count($I->grabTextFrom('main'), 'fallen through'), 'once on the dashboard');
        $I->amLoggedInAs($this->user($I, 'b'));
        foreach (["/events/$id", '/dashboard', '/notifications'] as $page) {
            $I->amOnPage($page);
            $I->dontSee('fallen through');
        }
    }

    public function emailInBothLanguagesSaysNothingMore(FunctionalTester $I): void
    {
        $this->haveSuggestion($I);
        $texts = [
            'en' => ['An event for you on SynCura', self::TEXT, ['said no', 'not going', 'declined', 'answer', 'cancelled', 'because', 'they ']],
            'sl' => ['Dogodek zate na SynCuri', 'Tvoje ujemanje za ta dogodek je žal odpadlo. Še vedno lahko greš, mi pa iščemo naprej zate.', ['ne gre', 'ne pride', 'zavrnil', 'odgovor', 'odpovedan', 'ker ', 'oseba']],
        ];
        $this->user($I, 'b')->setLocale('sl'); // the other person's language makes no difference
        $this->user($I, 'a')->setLocale('en');
        $I->flushToDatabase();
        $this->answer($I, 'a', true);
        $this->answer($I, 'b', false);
        $this->at($I, '14:00');
        $notification = $I->grabEntityFromRepository(Notification::class, ['type' => NotificationType::FallenThrough]);
        foreach ($texts as $locale => [$subject, $text, $forbidden]) {
            if ('sl' === $locale) {
                $this->user($I, 'a')->setLocale('sl');
                $I->flushToDatabase();
                $I->grabService(Notifier::class)->tell(NotificationType::FallenThrough, $notification->getEvent(), [$this->user($I, 'a')]);
            }
            $emails = $I->grabQueuedEmails('a@example.com');
            $email = end($emails);
            $I->assertSame($subject, $email->getSubject());
            foreach ([(string) $email->getTextBody(), html_entity_decode(strip_tags((string) $email->getHtmlBody()))] as $body) {
                $body = (string) preg_replace('/\s+/', ' ', $body);
                $I->assertStringContainsString($text, $body);
                foreach (['b@example.com', ...$forbidden] as $word) {
                    $I->assertStringNotContainsStringIgnoringCase($word, $body);
                }
            }
        }
    }

    public function theOtherOrder(FunctionalTester $I): void
    {
        $this->haveSuggestion($I);
        $this->answer($I, 'b', false);
        $this->at($I, '12:00');
        $this->assertTold($I, a: 0);
        $this->answer($I, 'a', true);
        $this->at($I, '12:59');
        $this->assertTold($I, a: 0);
        $this->at($I, '13:00');
        $this->assertTold($I, a: 1);
    }

    public function changeOfMindWithinTheHour(FunctionalTester $I): void
    {
        $this->haveSuggestion($I);
        $this->answer($I, 'a', true);
        $this->at($I, '12:00');
        $this->answer($I, 'b', false);
        $this->at($I, '12:30');
        $this->answer($I, 'b', true);
        $this->at($I, '15:00');
        $this->assertTold($I, a: 0);
        $I->assertSame(AttemptStatus::Open, $this->attempt($I)->getStatus());

        // No again: a new hour.
        $this->answer($I, 'b', false);
        $this->at($I, '15:59');
        $this->assertTold($I, a: 0);
        // The one who was going isn't any more.
        $this->answer($I, 'a', false);
        $this->at($I, '18:00');
        $this->assertTold($I, a: 0);
    }

    public function afterwardsItStaysClosed(FunctionalTester $I): void
    {
        $this->haveSuggestion($I);
        $this->answer($I, 'a', true);
        $this->answer($I, 'b', false);
        $this->at($I, '14:00');
        $this->assertTold($I, a: 1);

        $this->answer($I, 'b', true);
        $attempt = $this->attempt($I);
        $I->assertSame([AttemptStatus::Declined, MatchStatus::Found], [$attempt->getStatus(), $attempt->getMatch()->getStatus()]);
        // Now the other way round: nobody is told a second time.
        $this->answer($I, 'a', false);
        $this->at($I, '18:00');
        $this->assertTold($I, a: 1);
        $I->amLoggedInAs($this->user($I, 'a'));
        $I->amOnPage('/events/'.$this->event($I)->getId());
        $I->dontSeeElement('#fallen-through');

        // The answers still count for the event.
        $this->answer($I, 'a', true);
        $this->at($I, '20:00');
        $this->assertTold($I, a: 1);
        $I->amOnPage('/events/'.$this->event($I)->getId());
        $I->see('You’re going.');
        $I->seeElement('#fallen-through');
    }

    public function anotherOpenMatchAtTheSameEvent(FunctionalTester $I): void
    {
        $this->haveSuggestion($I);
        $a = $this->user($I, 'a');
        $c = $I->haveAvailableUser(Side::Soulmate, 'c@example.com');
        $other = new HiddenMatch($a, $c, Side::Soulmate, $this->attempt($I)->getMatch()->getCity(), 70, new \DateTimeImmutable());
        $I->haveInRepository($other);
        $attempt = new Attempt($other, $this->event($I), new \DateTimeImmutable());
        $attempt->send(new \DateTimeImmutable());
        $I->haveInRepository($attempt);

        $this->answer($I, 'a', true);
        $this->answer($I, 'b', false);
        $this->at($I, '14:00');
        $this->assertTold($I, a: 0);

        // The other match falls through as well.
        $this->answer($I, 'c', false);
        $this->at($I, '16:00');
        $I->assertNotNull($this->attempt($I)->getFellThroughAt());
        $this->assertTold($I, a: 1);
    }

    public function shortlyBeforeTheEventThereIsNoWait(FunctionalTester $I): void
    {
        $this->haveSuggestion($I);
        $this->answer($I, 'a', true);
        $this->answer($I, 'b', true);
        $start = $this->event($I)->getStartsAt();
        $I->haveTime($start->modify('-59 minutes')->format('Y-m-d H:i:s'));
        $this->answer($I, 'b', false);
        $this->assertTold($I, a: 1); // without the task that runs every five minutes
        $I->grabService(SuggestionTasks::class)();
        $this->assertTold($I, a: 1);
    }

    public function noAnswerInTimeAndThenNo(FunctionalTester $I): void
    {
        $this->haveSuggestion($I);
        $this->answer($I, 'a', true);
        $start = $this->event($I)->getStartsAt();
        $I->haveTime($start->modify('-20 hours')->format('Y-m-d H:i:s'));
        $I->grabService(SuggestionTasks::class)();
        $I->assertSame(AttemptStatus::NoAnswer, $this->attempt($I)->getStatus());
        $this->assertTold($I, a: 0);
        $this->answer($I, 'b', false);
        $I->haveTime($start->modify('-19 hours')->format('Y-m-d H:i:s'));
        $I->grabService(SuggestionTasks::class)();
        $this->assertTold($I, a: 1);
    }

    public function emailSettingsAreFollowed(FunctionalTester $I): void
    {
        $this->haveSuggestion($I);
        $this->user($I, 'a')->setEventEmails(false);
        $I->flushToDatabase();
        $this->answer($I, 'a', true);
        $this->answer($I, 'b', false);
        $this->at($I, '14:00');
        $this->assertTold($I, a: 1, emails: 0);
    }

    public function cancelledEventSaysOnlyThat(FunctionalTester $I): void
    {
        $this->haveSuggestion($I);
        $this->answer($I, 'a', true);
        $this->answer($I, 'b', false);
        $I->grabService(EventManager::class)->cancel($this->event($I));
        $this->at($I, '14:00');
        $this->assertTold($I, a: 0);
    }

    /** If only the silence of the other one led to the message, a missing message would say that there was a no. */
    public function cancellationSaysNothingAboutANo(FunctionalTester $I): void
    {
        $this->haveSuggestion($I);
        $this->answer($I, 'b', false);
        $I->grabService(EventManager::class)->cancel($this->event($I));
        $told = array_map(static fn (Notification $notification): string => $notification->getUser()->getEmail(), $I->grabEntitiesFromRepository(Notification::class, ['type' => NotificationType::Cancelled]));
        $I->assertSame(['a@example.com'], $told);
    }

    private function haveSuggestion(FunctionalTester $I): void
    {
        $I->haveTime('2030-01-10 11:00');
        $match = $I->haveMatch();
        $I->haveEvent('Concert', '+5 days 19:00');
        $manager = $I->grabService(AttemptManager::class);
        $manager->plan($match);
        $manager->sendDue(all: true);
    }

    private function at(FunctionalTester $I, string $time): void
    {
        $I->haveTime("2030-01-10 $time");
        $I->grabService(SuggestionTasks::class)();
    }

    private function answer(FunctionalTester $I, string $who, bool $going): void
    {
        $I->grabService(EventAnswers::class)->answer($this->user($I, $who), $this->event($I), $going);
    }

    private function user(FunctionalTester $I, string $who): User
    {
        return $I->grabEntityFromRepository(User::class, ['email' => "$who@example.com"]);
    }

    private function event(FunctionalTester $I): Event
    {
        return $I->grabEntityFromRepository(Event::class, ['title' => 'Concert']);
    }

    private function attempt(FunctionalTester $I): Attempt
    {
        return $I->grabEntitiesFromRepository(Attempt::class)[0];
    }

    /** b never gets it. */
    private function assertTold(FunctionalTester $I, int $a, ?int $emails = null): void
    {
        $told = $I->grabEntitiesFromRepository(Notification::class, ['type' => NotificationType::FallenThrough]);
        $I->assertSame(array_fill(0, $a, 'a@example.com'), array_map(static fn (Notification $notification): string => $notification->getUser()->getEmail(), $told));
        foreach (['a' => $emails ?? $a, 'b' => 0] as $who => $count) {
            $I->assertCount($count, array_filter($I->grabQueuedEmails("$who@example.com"), static fn ($email): bool => str_contains((string) $email->getTextBody(), 'fallen through')));
        }
    }

    private function assertSaysNothingMore(FunctionalTester $I, string $text): void
    {
        foreach (['b@example.com', 'cancelled', 'said no', 'declined', 'not going to'] as $word) {
            $I->assertStringNotContainsStringIgnoringCase($word, $text);
        }
    }
}
