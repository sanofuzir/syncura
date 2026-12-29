<?php

declare(strict_types=1);

namespace App\Command;

use App\Availability\Availability;
use App\Dev\DemoData;
use App\Dev\DemoEvents;
use App\Dev\DemoPeople;
use App\Dev\TestAccounts;
use App\Enum\ChallengeStage;
use App\Enum\Side;
use App\Repository\ProfileRepository;
use App\Repository\UserRepository;
use App\Side\SideManager;
use App\Verification\VerificationManager;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\When;

#[When('dev')]
#[When('test')]
#[AsCommand('app:demo-data', 'Fills the local database with made-up users (safe to run again)')]
final readonly class DemoDataCommand
{
    public function __construct(
        private DemoData $demo,
        private DemoEvents $events,
        private UserRepository $users,
        private ProfileRepository $profiles,
        private SideManager $sides,
        private VerificationManager $verifications,
        private Availability $availability,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option('Remove the demo users and the test accounts first')]
        bool $reset = false,
        #[Option('Change nothing else: demo events somebody is going to were two days ago, to test the question after an event')]
        bool $eventsOver = false,
        #[Option('Change nothing else: the answers to demo events are one hour older, to test the message about a match that has fallen through')]
        bool $hourOver = false,
        #[Option('Change nothing else: "before" and "at" move the demo events somebody is going to to tomorrow or to now, "after" makes confirmed matches two days old, to test the challenges')]
        string $challenges = '',
    ): int {
        if ('' !== $challenges) {
            $stage = ['before' => ChallengeStage::BeforeEvent, 'at' => ChallengeStage::AtEvent, 'after' => ChallengeStage::AfterMatch][$challenges] ?? null;
            if (!$stage) {
                $io->error('Choose before, at or after.');

                return Command::INVALID;
            }
            $io->success((ChallengeStage::AfterMatch === $stage ? 'Confirmed matches' : 'Events').' moved: '.$this->events->moveToChallenges($stage).'. The challenges are given.');

            return Command::SUCCESS;
        }
        if ($hourOver) {
            $io->success('One hour has passed. People told that their match has fallen through: '.$this->events->passHour().'.');

            return Command::SUCCESS;
        }
        if ($eventsOver) {
            $io->success($this->events->finish().' events are over now.');

            return Command::SUCCESS;
        }
        if ($reset) {
            $io->text($this->demo->remove().' demo users removed.');
        }
        $password = bin2hex(random_bytes(6));
        $skipped = $this->demo->create($password);

        $rows = [];
        foreach ($this->users->findBy(['demo' => true], ['email' => 'ASC']) as $user) {
            $profile = $this->profiles->findOneFor($user);
            $on = array_filter(Side::cases(), fn (Side $side): bool => $this->availability->isAvailable($user, $side));
            $rows[] = [
                $user->getEmail(),
                $user->isAdmin() ? 'admin' : $profile?->getDisplayName(),
                implode(', ', array_map(static fn (Side $side): string => $side->label(), $this->sides->getActive($user))),
                $profile?->getCity()?->getName(),
                $this->verifications->getStatus($user)->label(),
                implode(', ', array_map(static fn (Side $side): string => $side->label(), $on)),
            ];
        }
        $io->table(['Email', 'Name', 'Sides', 'City', 'Verification', 'Available for a match'], $rows);
        $io->table(['Pair', 'Expected'], array_map(null, array_keys(DemoPeople::pairs()), array_values(DemoPeople::pairs())));
        if ([] !== $skipped) {
            $io->warning('Left alone, because these accounts are not demo data: '.implode(', ', $skipped));
        }
        $io->text('Without a password, on this computer only: '.implode(', ', array_map(static fn (string $name): string => '/_dev/login/'.$name, array_keys(TestAccounts::ACCOUNTS))));
        $io->success(['admin@example.com and demo01 to demo40 have a new password after every run:', $password]);

        return Command::SUCCESS;
    }
}
