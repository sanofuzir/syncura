<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\AdminLog;
use App\Entity\Attempt;
use App\Entity\HiddenMatch;
use App\Entity\Report;
use App\Entity\Verification;
use App\Enum\AdminAction;
use App\Enum\ChallengeStage;
use App\Enum\EventStatus;
use App\Enum\ReportReason;
use App\Tests\Support\FunctionalTester;

/** A click on a row always opens Show, in every section of the admin menu, also in new ones. */
final class AdminShowCest
{
    public function rowsOpenShowInEverySection(FunctionalTester $I): void
    {
        $match = $this->haveSomethingInEverySection($I);
        $secrets = [$match->getFirst()->getPassword(), $I->grabEntityFromRepository(Verification::class, ['user' => $match->getFirst()])->getReference()];
        $I->amLoggedInAsAdmin();
        $I->amOnPage('/admin');
        $sections = array_values(array_filter(array_unique($I->grabMultiple('#main-menu a', 'href')), static fn (string $url): bool => 1 === preg_match('#/admin/(?!system$)[a-z-]+$#', $url)));
        $I->assertGreaterThanOrEqual(12, \count($sections));
        foreach ($sections as $section) {
            $I->amOnPage($section);
            $I->seeResponseCodeIsSuccessful();
            $rows = $I->grabMultiple('table.datagrid tbody tr', 'data-default-action-url');
            $I->assertNotEmpty($rows, $section);
            foreach ($rows as $url) {
                $I->assertMatchesRegularExpression('#/admin/[a-z-]+/\d+$#', (string) $url, "$section: a row opens Show");
            }
            $I->seeElement('table.datagrid .action-detail');
            $pages = [$I->grabPageSource()];
            $I->amOnPage($rows[0]);
            $I->seeResponseCodeIsSuccessful();
            $I->seeElement('body.ea-detail');
            $pages[] = $I->grabPageSource();
            foreach ($secrets as $secret) {
                $I->assertStringNotContainsString((string) $secret, implode('', $pages), $section);
            }
        }
    }

    public function editIsAButtonOnShowWhereItIsAllowed(FunctionalTester $I): void
    {
        $match = $this->haveSomethingInEverySection($I);
        $city = $match->getCity();
        $event = $I->haveEvent('Old one');
        $old = $event->getId();
        $event->setLocalStart($event->getLocalStart()->modify('-9 days'));
        $event->setLocalEnd($event->getLocalEnd()->modify('-9 days'));
        $draft = $I->haveEvent('Draft', status: EventStatus::Draft)->getId();
        $I->flushToDatabase();
        $I->amLoggedInAsAdmin();
        foreach (['city/'.$city->getId() => true, "event/$draft" => true, "event/$old" => false, 'hidden-match/'.$match->getId() => false, 'user/'.$match->getFirst()->getId() => false] as $page => $editable) {
            $I->amOnPage("/admin/$page");
            $I->seeResponseCodeIsSuccessful();
            $editable ? $I->seeElement('.action-edit') : $I->dontSeeElement('.action-edit');
        }
        // In use, so it can't be deleted here either.
        $I->amOnPage('/admin/city/'.$city->getId());
        $I->dontSeeElement('.action-delete');
        $I->amOnPage("/admin/event/$draft");
        $I->seeElement('.action-delete');
    }

    public function normalUsersDontSeeShow(FunctionalTester $I): void
    {
        $match = $this->haveSomethingInEverySection($I);
        $I->amLoggedInAs($match->getFirst());
        foreach (['hidden-match/'.$match->getId(), 'user/'.$match->getSecond()->getId(), 'attempt/1', 'verification/1'] as $page) {
            $I->amOnPage("/admin/$page");
            $I->seeResponseCodeIs(403);
        }
    }

    private function haveSomethingInEverySection(FunctionalTester $I): HiddenMatch
    {
        $match = $I->haveMatch();
        $now = new \DateTimeImmutable();
        $match->setNoEventSince($now);
        $I->haveChallenge('Say hello.', ChallengeStage::AtEvent);
        $event = $I->haveEvent();
        $I->haveInRepository(new Attempt($match, $event, $now));
        $I->haveInRepository(new Report($match->getFirst(), ReportReason::cases()[0], 'Rude.', $now, $event, $match->getSecond()));
        $I->haveInRepository(new AdminLog($match->getFirst(), $match->getSecond(), AdminAction::cases()[0], $now, 'Test'));

        return $match;
    }
}
