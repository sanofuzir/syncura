<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Consent\ConsentManager;
use App\Entity\Consent;
use App\Entity\User;
use App\Enum\ConsentType;
use App\Tests\Support\FunctionalTester;
use Doctrine\ORM\EntityManagerInterface;

final class ConsentCest
{
    public function legalPagesAreMarkedAsDrafts(FunctionalTester $I): void
    {
        foreach (['/terms' => 'Terms of use', '/privacy' => 'Privacy policy'] as $page => $title) {
            $I->amOnPage($page);
            $I->see($title, 'h1');
            $I->see('Draft, not legal advice', '.alert');
            $I->seeElement('footer a[href="'.$page.'"]');
        }
    }

    public function userGivesAndWithdrawsTheSensitiveConsent(FunctionalTester $I): void
    {
        $user = $I->amLoggedInAsUser();

        $I->amOnPage('/settings/privacy');
        $I->see('Texts you accepted', '#text-terms');
        $I->see('Privacy policy you were shown', '#text-privacy');
        $I->dontSeeCheckboxIsChecked('agreement[agree]');
        $I->submitForm('main form', []);
        $I->see('Please tick the box to continue.');
        $I->assertFalse($this->has($I, $user));

        $I->submitForm('main form', ['agreement[agree]' => '1']);
        $I->see('You agreed on');
        $I->assertTrue($this->has($I, $user));

        $I->click('Withdraw my consent');
        $I->see('Your sensitive answers are deleted.');
        $I->assertTrue($this->has($I, $user), 'nothing happens before the user confirms');
        $I->submitForm('#withdraw', []);
        $I->see('Your consent is withdrawn.');
        $I->assertFalse($this->has($I, $user));

        // The record stays as proof.
        $record = $I->grabEntityFromRepository(Consent::class, ['user' => $user->getId(), 'type' => ConsentType::SensitiveData]);
        $I->assertNotNull($record->getWithdrawnAt());
    }

    public function aNewVersionAsksAgain(FunctionalTester $I): void
    {
        $user = $I->haveUser();
        $I->grabService(EntityManagerInterface::class)
            ->createQuery('UPDATE '.Consent::class." c SET c.version = 'draft-0'")->execute();
        $I->grabService(EntityManagerInterface::class)->clear();
        $I->amLoggedInAs($user);

        $I->amOnPage('/');
        $I->seeCurrentRouteIs('app_consent_renew');
        $I->submitForm('main form', []);
        $I->see('Please tick the box to continue.');
        $I->submitForm('main form', ['agreement[agree]' => '1']);
        $I->seeCurrentRouteIs('app_dashboard');
        $I->assertCount(4, $I->grabEntitiesFromRepository(Consent::class, ['user' => $user->getId()]), 'the old records stay');
    }

    private function has(FunctionalTester $I, User $user): bool
    {
        return $I->grabService(ConsentManager::class)->has($user, ConsentType::SensitiveData);
    }
}
