<?php

declare(strict_types=1);

namespace App\Account;

use App\Entity\ChallengeSuggestion;
use App\Entity\Consent;
use App\Entity\EventAnswer;
use App\Entity\Interest;
use App\Entity\Notification;
use App\Entity\Passkey;
use App\Entity\SearchCriteria;
use App\Entity\User;
use App\Entity\UserSide;
use App\Entity\Verification;
use App\Enum\Gender;
use App\Repository\InterestRepository;
use App\Repository\ProfileRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * "Download my data" (GDPR, articles 15 and 20). Only what the user gave us or was told. It must never contain a hidden
 * match or anything about somebody else, and says so.
 */
final readonly class DataExport
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ProfileRepository $profiles,
        private InterestRepository $interests,
        private ClockInterface $clock,
    ) {
    }

    /** @return array<string, mixed> */
    public function of(User $user): array
    {
        $profile = $this->profiles->findOneFor($user);

        return [
            'about_this_file' => 'All data SynCura has about you. Left out: anything about other people, such as reports, blocks, people you met and possible matches. We can’t tell you about those without telling you about somebody else.',
            'created' => self::time($this->clock->now()),
            'account' => [
                'email' => $user->getEmail(),
                'email_confirmed' => $user->isEmailVerified(),
                'new_email_waiting_for_confirmation' => $user->getNewEmail(),
                'date_of_birth' => $user->getDateOfBirth()->format('Y-m-d'),
                'created' => self::time($user->getCreatedAt()),
                'last_login' => self::time($user->getLastLoginAt()),
                'two_step_login' => $user->hasTwoFactor(),
                'emails_about_events' => $user->wantsEventEmails(),
                'challenges' => $user->wantsChallenges(),
                'harder_challenges' => $user->wantsHarderChallenges(),
                'appearance' => $user->getTheme()->value,
                'language' => $user->getLocale(),
            ],
            'profile' => $profile ? [
                'name' => $profile->getDisplayName(),
                'city' => $profile->getCity()?->getName(),
                'gender' => $profile->getGender()?->value,
                'languages' => $profile->getLanguages(),
                'interests' => $profile->getInterests()->map(static fn (Interest $interest): string => $interest->getName())->getValues(),
                'about_me' => $profile->getBio(),
            ] : null,
            'sides' => array_map(static fn (UserSide $side): array => [
                'side' => $side->getSide()->value,
                'on' => $side->isEnabled(),
                'available_for_a_match' => $side->isAvailable(),
                'changed' => self::time($side->getChangedAt()),
            ], $this->rows(UserSide::class, $user)),
            'criteria' => array_map(fn (SearchCriteria $criteria): array => [
                'side' => $criteria->getSide()->value,
                'ages' => [$criteria->getMinAge(), $criteria->getMaxAge()],
                'genders' => array_map(static fn (Gender $gender): string => $gender->value, $criteria->getGenders()),
                'goal' => $criteria->getGoal()?->value,
                'preferences' => array_map(fn (array $options): array => array_map($this->preference(...), $options), $criteria->getPreferences()),
                'your_answers' => $criteria->getAbout(),
            ], $this->rows(SearchCriteria::class, $user)),
            'consents' => array_map(static fn (Consent $consent): array => [
                'text' => $consent->getType()->value,
                'version' => $consent->getVersion(),
                'given' => self::time($consent->getGivenAt()),
                'withdrawn' => self::time($consent->getWithdrawnAt()),
            ], $this->rows(Consent::class, $user)),
            'passkeys' => array_map(static fn (Passkey $passkey): array => [
                'name' => $passkey->getName(),
                'added' => self::time($passkey->getCreatedAt()),
                'last_used' => self::time($passkey->getLastUsedAt()),
            ], $this->rows(Passkey::class, $user)),
            'verifications' => array_map(fn (Verification $verification): array => [
                'status' => $verification->getStatusAt($this->clock->now())->value,
                'started' => self::time($verification->getStartedAt()),
                'finished' => self::time($verification->getFinishedAt()),
                'valid_until' => self::time($verification->getValidUntil()),
            ], $this->rows(Verification::class, $user)),
            'event_answers' => array_map(static fn (EventAnswer $answer): array => [
                'event' => $answer->getEvent()->getTitle(),
                'going' => $answer->isGoing(),
                'answered' => self::time($answer->getAnsweredAt()),
                'your_code' => $answer->getCode(),
            ], $this->rows(EventAnswer::class, $user)),
            'challenges' => array_map(static fn (ChallengeSuggestion $suggestion): array => [
                'text' => $suggestion->getChallenge()->getText(),
                'event' => $suggestion->getEvent()->getTitle(),
                'received' => self::time($suggestion->getCreatedAt()),
                'your_answer' => $suggestion->getAnswer()?->value,
                'answered' => self::time($suggestion->getAnsweredAt()),
            ], $this->rows(ChallengeSuggestion::class, $user)),
            'notifications' => array_map(static fn (Notification $notification): array => [
                'type' => $notification->getType()->value,
                'event' => $notification->getEvent()->getTitle(),
                'sent' => self::time($notification->getCreatedAt()),
            ], $this->rows(Notification::class, $user)),
        ];
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return list<T>
     */
    private function rows(string $class, User $user): array
    {
        return $this->entityManager->getRepository($class)->findBy(['user' => $user], ['id' => 'ASC']);
    }

    private function preference(string $option): string
    {
        return str_starts_with($option, 'interest:')
            ? 'interest: '.($this->interests->find((int) substr($option, 9))?->getName() ?? 'not in the list any more')
            : $option;
    }

    private static function time(?\DateTimeImmutable $time): ?string
    {
        return $time?->format(\DateTimeInterface::ATOM);
    }
}
