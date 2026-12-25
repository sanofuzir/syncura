<?php

declare(strict_types=1);

namespace App\Enum;

/** What a user needs to be available for a match. */
enum Requirement: string
{
    case NotBlocked = 'not_blocked';
    /** An admin or a report paused matching. The switch stays as it is, and there is no email. */
    case NotPaused = 'not_paused';
    case EmailConfirmed = 'email_confirmed';
    case Consents = 'consents';
    case SideOn = 'side_on';
    case Adult = 'adult';
    case Verified = 'verified';
    case SensitiveConsent = 'sensitive_consent';
    case Profile = 'profile';
    case OpenCity = 'open_city';
    case Criteria = 'criteria';
    /** Not two months without a login. */
    case Active = 'active';

    /** What the user has to do. */
    public function todo(): string
    {
        return match ($this) {
            self::NotBlocked => 'Your account is blocked',
            self::NotPaused => 'Matching is paused for you at the moment. You don’t have to do anything',
            self::EmailConfirmed => 'Confirm your email address',
            self::Consents => 'Accept the current terms of use',
            self::SideOn => 'Switch this side on',
            self::Adult => 'You have to be 18 or over',
            self::Verified => 'Get verified',
            self::SensitiveConsent => 'Agree that we save your sensitive answers',
            self::Profile => 'Complete your profile',
            self::OpenCity => 'Wait until SynCura opens in your city, or choose another city',
            self::Criteria => 'Say who you’re looking for',
            self::Active => 'Log in again',
        };
    }

    /** Why the switch went off by itself. */
    public function reason(): string
    {
        return match ($this) {
            self::NotBlocked => 'Your account is blocked.',
            self::NotPaused => 'Matching is paused for you at the moment.',
            self::EmailConfirmed => 'Your email address isn’t confirmed.',
            self::Consents => 'The terms of use or the privacy policy changed and you haven’t accepted them yet.',
            self::SideOn => 'You switched this side off.',
            self::Adult => 'SynCura is only for people aged 18 or over.',
            self::Verified => 'Your verification has expired or isn’t valid any more.',
            self::SensitiveConsent => 'You haven’t agreed that we save your sensitive answers.',
            self::Profile => 'Your profile isn’t complete.',
            self::OpenCity => 'SynCura isn’t open in your city at the moment.',
            self::Criteria => 'You haven’t said who you’re looking for.',
            self::Active => 'You haven’t logged in for 60 days.',
        };
    }

    /** The page where the user can fix it, or null. */
    public function route(): ?string
    {
        return match ($this) {
            self::EmailConfirmed => 'app_verify_email_pending',
            self::Consents => 'app_consent_renew',
            self::SideOn => 'app_sides',
            self::Verified => 'app_verification',
            self::SensitiveConsent => 'app_settings_privacy',
            self::Profile, self::OpenCity => 'app_profile',
            self::Criteria => 'app_criteria',
            default => null,
        };
    }
}
