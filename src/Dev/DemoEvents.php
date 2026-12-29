<?php

declare(strict_types=1);

namespace App\Dev;

use App\Entity\City;
use App\Entity\Event;
use App\Entity\EventAnswer;
use App\Entity\HiddenMatch;
use App\Entity\User;
use App\Entity\Venue;
use App\Enum\ChallengeStage;
use App\Enum\EventStatus;
use App\Enum\MatchStatus;
use App\Enum\Side;
use App\Repository\EventAnswerRepository;
use App\Repository\EventRepository;
use App\Repository\InterestRepository;
use App\Repository\VenueRepository;
use App\Suggestion\AttemptManager;
use App\Suggestion\SuggestionTasks;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\When;

/** Made-up events in the open cities over the next 30 days, one of them cancelled. */
#[When('dev')]
#[When('test')]
final readonly class DemoEvents
{
    /** City => venue => address */
    private const VENUES = [
        'Ljubljana' => ['City Gallery Café' => 'Mestni trg 5', 'Tivoli Park' => 'Tivoli', 'Old Power Station' => 'Slomškova 18'],
        'Vienna' => ['Museum Quarter' => 'Museumsplatz 1', 'Prater' => 'Prater 1'],
    ];

    /** [title, city, venue, days from now, start, hours, side, interests, cancelled] */
    private const EVENTS = [
        ['Morning hike to Rožnik', 'Ljubljana', 'Tivoli Park', 4, '09:00', 3, null, ['Hiking']],
        ['Open-air cooking evening', 'Ljubljana', 'City Gallery Café', 6, '18:30', 3, null, ['Cooking']],
        ['Jazz night', 'Ljubljana', 'Old Power Station', 8, '20:00', 2, Side::Soulmate, ['Live music']],
        ['Board games for everybody', 'Ljubljana', 'City Gallery Café', 9, '18:00', 4, Side::Orbit, ['Board games']],
        ['City bike tour', 'Ljubljana', 'Tivoli Park', 12, '10:00', 3, null, ['Cycling', 'Travel']],
        ['Short film evening', 'Ljubljana', 'Old Power Station', 15, '19:30', 2, null, ['Cinema'], true],
        ['Yoga in the park', 'Ljubljana', 'Tivoli Park', 18, '08:30', 1, Side::Orbit, ['Yoga']],
        ['Travel stories: the Balkans', 'Ljubljana', 'City Gallery Café', 24, '19:00', 2, null, ['Travel', 'Reading']],
        ['Museum night', 'Vienna', 'Museum Quarter', 5, '19:00', 3, null, ['Museums']],
        ['Prater run and coffee', 'Vienna', 'Prater', 10, '09:30', 2, Side::Orbit, ['Hiking', 'Yoga']],
        ['Classical concert', 'Vienna', 'Museum Quarter', 16, '19:30', 2, Side::Soulmate, ['Live music']],
        ['Book swap', 'Vienna', 'Museum Quarter', 27, '17:00', 2, null, ['Reading']],
    ];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private EventRepository $events,
        private EventAnswerRepository $answers,
        private SuggestionTasks $tasks,
        private AttemptManager $attempts,
        private VenueRepository $venues,
        private InterestRepository $interests,
        private ClockInterface $clock,
    ) {
    }

    /** As if the demo events somebody is going to were two days ago, so the question after an event can be tested. */
    public function finish(): int
    {
        $count = 0;
        foreach ($this->events->findBy(['demo' => true, 'status' => EventStatus::Published]) as $event) {
            if (!$event->hasStarted($this->clock->now()) && $this->answers->count(['event' => $event, 'going' => true])) {
                $local = new \DateTimeImmutable($this->clock->now()->modify('-2 days')->format('Y-m-d').' 18:00');
                $event->setLocalStart($local);
                $event->setLocalEnd($local->modify('+2 hours'));
                ++$count;
            }
        }
        $this->entityManager->flush();
        ($this->tasks)();

        return $count;
    }

    /**
     * Moves time for the challenges: the demo events somebody is going to start tomorrow or started ten minutes ago, or the
     * confirmed matches of demo users are two days old.
     */
    public function moveToChallenges(ChallengeStage $stage): int
    {
        $count = 0;
        if (ChallengeStage::AfterMatch === $stage) {
            $count = $this->entityManager->createQuery('UPDATE '.HiddenMatch::class.' m SET m.closedAt = :then WHERE m.status = :confirmed AND m.first IN (SELECT u.id FROM '.User::class.' u WHERE u.demo = true)')
                ->execute(['then' => $this->clock->now()->modify('-2 days'), 'confirmed' => MatchStatus::Confirmed]);
            $this->entityManager->clear();
        } else {
            foreach ($this->events->findBy(['demo' => true, 'status' => EventStatus::Published]) as $event) {
                if ($event->getEndsAt() > $this->clock->now() && $this->answers->count(['event' => $event, 'going' => true])) {
                    $start = $this->clock->now()->modify(ChallengeStage::BeforeEvent === $stage ? '+23 hours' : '-10 minutes');
                    $local = new \DateTimeImmutable($start->setTimezone(new \DateTimeZone((string) $event->getCity()?->getTimezone()))->format('Y-m-d H:i'));
                    $event->setLocalStart($local);
                    $event->setLocalEnd($local->modify('+2 hours'));
                    ++$count;
                }
            }
            $this->entityManager->flush();
        }
        ($this->tasks)();

        return $count;
    }

    /** As if everybody had answered one hour earlier, to test the message about a match that has fallen through. */
    public function passHour(): int
    {
        $this->entityManager->createQuery('UPDATE '.EventAnswer::class." a SET a.answeredAt = DATE_SUB(a.answeredAt, 1, 'HOUR') WHERE a.event IN (SELECT e.id FROM ".Event::class.' e WHERE e.demo = true AND e.startsAt > :now)')
            ->execute(['now' => $this->clock->now()]);
        $this->entityManager->clear();

        return $this->attempts->tellFallenThrough();
    }

    /** Venues stay, like cities. */
    public function remove(): void
    {
        $this->entityManager->createQuery('DELETE FROM '.Event::class.' e WHERE e.demo = true')->execute();
    }

    /**
     * Only when no demo event is still to come, so running it again makes no duplicates.
     *
     * @param array<string, City> $cities by name
     */
    public function create(array $cities): void
    {
        foreach ($this->events->findBy(['demo' => true]) as $event) {
            if (!$event->hasStarted($this->clock->now())) {
                return;
            }
        }
        foreach (self::EVENTS as $row) {
            [$title, $city, $place, $days, $start, $hours, $side, $interests] = $row;
            $today = $this->clock->now()->setTimezone(new \DateTimeZone($cities[$city]->getTimezone()));
            $local = new \DateTimeImmutable($today->modify("+$days days")->format('Y-m-d ').$start);
            $event = new Event();
            $event->setDemo(true);
            $event->setTitle($title);
            $event->setDescription('A made-up event of the demo data. Come as you are, no experience needed.');
            $event->setVenue($this->getVenue($place, $cities[$city]));
            $event->setLocalStart($local);
            $event->setLocalEnd($local->modify("+$hours hours"));
            $event->setSide($side);
            $event->setStatus(isset($row[8]) ? EventStatus::Cancelled : EventStatus::Published);
            foreach ($this->interests->findBy(['name' => $interests]) as $interest) {
                $event->addInterest($interest);
            }
            $this->entityManager->persist($event);
        }
        $this->entityManager->flush();
    }

    private function getVenue(string $name, City $city): Venue
    {
        $venue = $this->venues->findOneBy(['name' => $name, 'city' => $city]);
        if (!$venue) {
            $venue = new Venue();
            $venue->setName($name);
            $venue->setAddress(self::VENUES[$city->getName()][$name]);
            $venue->setCity($city);
            $venue->setPublic(true);
            $this->entityManager->persist($venue);
            $this->entityManager->flush();
        }

        return $venue;
    }
}
