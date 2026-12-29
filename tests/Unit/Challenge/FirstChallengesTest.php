<?php

declare(strict_types=1);

namespace App\Tests\Unit\Challenge;

use App\Challenge\FirstChallenges;
use App\Entity\Challenge;
use App\Tests\Support\UnitTester;
use Codeception\Test\Unit;

final class FirstChallengesTest extends Unit
{
    protected UnitTester $tester;

    public function testTwoRunsMakeNoDuplicatesAndKeepWhatAnAdminChanged(): void
    {
        $this->assertStringContainsString('New challenges: 60 of 60', $this->tester->runSymfonyConsoleCommand('app:challenges:import'));
        $challenges = $this->tester->grabEntitiesFromRepository(Challenge::class);
        $this->assertCount(60, $challenges);
        $challenges[0]->setText('Changed by an admin');
        $challenges[0]->setTranslations(['sl' => 'Spremenil admin']);
        $challenges[0]->setActive(true);
        $this->tester->flushToDatabase();

        $this->assertStringContainsString('New challenges: 0 of 60', $this->tester->runSymfonyConsoleCommand('app:challenges:import'));
        $this->tester->clearEntityManager();
        $this->assertCount(60, $this->tester->grabEntitiesFromRepository(Challenge::class));
        $this->assertCount(1, $this->tester->grabEntitiesFromRepository(Challenge::class, ['active' => true]));
        $changed = $this->tester->grabEntityFromRepository(Challenge::class, ['active' => true]);
        $this->assertSame(['Changed by an admin', 'Spremenil admin'], [$changed->getText(), $changed->getNameIn('sl')]);
    }

    public function testEveryOneIsValidInBothLanguages(): void
    {
        $this->tester->runSymfonyConsoleCommand('app:challenges:import');
        $groups = $texts = [];
        foreach ($this->tester->grabEntitiesFromRepository(Challenge::class) as $challenge) {
            $key = (string) $challenge->getImportKey();
            $this->assertCount(0, $this->tester->grabService('validator')->validate($challenge), $key);
            $this->assertFalse($challenge->isActive(), $key);
            $slovenian = $challenge->getTranslations()['sl'] ?? '';
            $this->assertNotSame('', $slovenian, $key);
            $this->assertLessThanOrEqual(300, mb_strlen($slovenian), $key);
            $this->assertNotSame($challenge->getText(), $slovenian, $key);
            $groups[$challenge->getStage()->value.$challenge->getType()->value.$challenge->getDifficulty()] = true;
            $groups[$challenge->getStage()->value.($challenge->getSide()->value ?? 'both')] = true;
            array_push($texts, $challenge->getText(), $slovenian);
        }
        $this->assertCount(3 * 2 * 5 + 3 * 3, $groups, 'every stage has both types in all difficulties, and all sides');
        $this->assertCount(120, array_unique($texts));
    }

    /** A first check only: an admin reads each one before it is switched on. */
    public function testNoneSuggestsAMatchOrBreaksTheRules(): void
    {
        $never = '/\b(match|matched|partner|suggested|chosen for you|kiss|sex|drink|beer|wine|bar|money|pay|phone number|email|address|instagram)\b|ujemanj|partner|izbral|poljub|spoln|pij|pivo|vino|denar|plača|številk|naslov/iu';
        foreach (FirstChallenges::LIST as $key => [, , , , $english, $slovenian]) {
            $this->assertDoesNotMatchRegularExpression($never, $english.' '.$slovenian, $key);
        }
    }
}
