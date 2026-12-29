<?php

declare(strict_types=1);

namespace App\Dev;

use App\Availability\Availability;
use App\Challenge\FirstChallenges;
use App\Consent\ConsentManager;
use App\Entity\City;
use App\Entity\Consent;
use App\Entity\Interest;
use App\Entity\Profile;
use App\Entity\SearchCriteria;
use App\Entity\User;
use App\Entity\Verification;
use App\Enum\ConsentType;
use App\Enum\Side;
use App\Repository\ChallengeRepository;
use App\Repository\CityRepository;
use App\Repository\InterestRepository;
use App\Repository\ProfileRepository;
use App\Repository\UserRepository;
use App\Side\SideManager;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\When;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/** Fills a local database with made-up users. SynCura never has fake profiles, so this doesn't exist in prod. */
#[When('dev')]
#[When('test')]
final readonly class DemoData
{
    public const ADMIN = 'admin@example.com';

    /** Name => [country, time zone, latitude, longitude, open, name in Slovenian] */
    private const CITIES = [
        'Ljubljana' => ['SI', 'Europe/Ljubljana', 46.0569, 14.5058, true, 'Ljubljana'],
        'Vienna' => ['AT', 'Europe/Vienna', 48.2082, 16.3738, true, 'Dunaj'],
        'Berlin' => ['DE', 'Europe/Berlin', 52.52, 13.405, false, 'Berlin'],
        'Zagreb' => ['HR', 'Europe/Zagreb', 45.815, 15.9819, false, 'Zagreb'],
    ];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserRepository $users,
        private CityRepository $cities,
        private InterestRepository $interests,
        private ProfileRepository $profiles,
        private TestAccounts $testAccounts,
        private DemoEvents $events,
        private FirstChallenges $firstChallenges,
        private ChallengeRepository $challenges,
        private ConsentManager $consents,
        private SideManager $sides,
        private Availability $availability,
        private UserPasswordHasherInterface $hasher,
        private ClockInterface $clock,
    ) {
    }

    /** Removes only what this class, DemoEvents and TestAccounts made. Cities and venues stay. */
    public function remove(): int
    {
        $this->events->remove();
        $this->entityManager->createQuery('DELETE FROM '.Consent::class.' c WHERE c.user IN (SELECT u FROM '.User::class.' u WHERE u.demo = true)')->execute(); // would stay otherwise
        $count = $this->entityManager->createQuery('DELETE FROM '.User::class.' u WHERE u.demo = true')->execute();
        $this->entityManager->clear();

        return $count;
    }

    /**
     * Makes everybody who doesn't exist yet and gives all demo users (not the test accounts) this password.
     *
     * @return list<string> addresses that belong to an account that isn't demo data: left alone
     */
    public function create(#[\SensitiveParameter] string $password): array
    {
        $cities = $this->createCities();
        $this->events->create($cities);
        $this->createChallenges();
        $skipped = [];
        $hash = null;
        foreach ([null, ...DemoPeople::all()] as $person) {
            $email = $person->email ?? self::ADMIN;
            $user = $this->users->findOneByEmail($email);
            if ($user && !$user->isDemo()) {
                $skipped[] = $email;

                continue;
            }
            $isNew = null === $user;
            $user ??= $this->newUser($email, $person->age ?? 40);
            $user->setRoles($person ? [] : ['ROLE_ADMIN']);
            $user->setPassword($hash ??= $this->hasher->hashPassword($user, $password)); // one hash for all: much faster
            $this->entityManager->flush();
            if ($isNew && $person) {
                $this->fill($user, $person, $cities[$person->city]);
            }
        }

        $this->testAccounts->create();
        foreach (DemoPeople::testAccounts() as $name => $person) {
            $user = $this->testAccounts->find($name);
            if ($user && !$this->profiles->findOneFor($user)) {
                $this->fill($user, $person, $cities[$person->city]);
            }
        }

        return $skipped;
    }

    /** The easier ones are switched on, but only when none is: an admin's own choice stays. */
    private function createChallenges(): void
    {
        $this->firstChallenges->import();
        if (0 === $this->challenges->count(['active' => true])) {
            foreach ($this->challenges->findBy(['difficulty' => [1, 2]]) as $challenge) {
                $challenge->setActive(null !== $challenge->getImportKey());
            }
            $this->entityManager->flush();
        }
    }

    /** @return array<string, City> */
    private function createCities(): array
    {
        $cities = [];
        foreach (self::CITIES as $name => [$country, $timezone, $latitude, $longitude, $open, $slovenian]) {
            $cities[$name] = $this->cities->findOneBy(['name' => $name, 'country' => $country]);
            if (!$cities[$name]) {
                $cities[$name] = new City($name, $country, $timezone, $latitude, $longitude);
                $cities[$name]->setOpen($open);
                $this->entityManager->persist($cities[$name]);
            }
            $cities[$name]->setTranslations($cities[$name]->getTranslations() + ['sl' => $slovenian]); // what an admin entered stays
        }
        $this->entityManager->flush();

        return $cities;
    }

    private function newUser(string $email, int $age): User
    {
        $now = $this->clock->now();
        $user = (new User($email, new \DateTimeImmutable(((int) $now->format('Y') - $age - 1).'-12-31'), $now))->setEmailVerified(true)->setDemo(true);
        $user->setLastLoginAt($now);
        $this->entityManager->persist($user);
        $this->consents->give($user, ConsentType::Terms, ConsentType::Privacy);

        return $user;
    }

    private function fill(User $user, DemoPerson $person, City $city): void
    {
        $this->sides->choose($user, $person->sides);
        $profile = new Profile($user);
        $profile->setDisplayName($person->name);
        $profile->setCity($city);
        $profile->setLanguages($person->languages);
        $interests = array_map(fn (string $name): ?Interest => $this->interests->findOneBy(['name' => $name]), $person->interests);
        array_walk($interests, static fn (?Interest $interest) => $interest && $profile->addInterest($interest));
        if (\in_array(Side::Soulmate, $person->sides, true)) {
            $this->consents->give($user, ConsentType::SensitiveData);
            $profile->setGender($person->gender);
        }
        $this->entityManager->persist($profile);

        foreach ($person->sides as $side) {
            $criteria = new SearchCriteria($user, $side, ...$person->ages);
            $criteria->setGenders(Side::Soulmate === $side ? $person->genders : []);
            $criteria->setGoal($person->goals[$side->value]);
            $criteria->setPreferences([array_map(static fn (?Interest $interest): ?string => $interest ? 'interest:'.$interest->getId() : null, \array_slice($interests, 0, 2))]);
            $criteria->setAbout(Side::Soulmate === $side ? ['smoking' => 'smoking:no'] : ['time' => ['time:weekends']]);
            $this->entityManager->persist($criteria);
        }
        if ('' !== $person->verified) {
            $start = $this->clock->now()->modify('-2 weeks');
            $verification = new Verification($user, bin2hex(random_bytes(16)), $start);
            $verification->verify($start, $this->clock->now()->modify($person->verified));
            $this->entityManager->persist($verification);
        }
        $this->entityManager->flush();
        if ($person->available) {
            array_map(fn (Side $side): bool => $this->availability->switchOn($user, $side), $person->sides); // only if allowed
        }
    }
}
