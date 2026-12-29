<?php

declare(strict_types=1);

namespace App\Tests\Unit\Challenge;

use App\Challenge\FirstChallenges;
use App\Entity\Challenge;
use App\Migrations\Version20261229180000;
use App\Tests\Support\UnitTester;
use Codeception\Test\Unit;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Psr\Log\NullLogger;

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

    /** The import never changes one that is there, so a migration corrects the wording. */
    public function testBetterWordingOnlyWhenTheTextIsStillTheOriginal(): void
    {
        $this->tester->runSymfonyConsoleCommand('app:challenges:import');
        $new = FirstChallenges::LIST['after-dare-2-orbit'][5];
        $this->assertStringStartsWith('Odigrajta igro', $new);
        $connection = $this->tester->grabService(Connection::class);
        foreach (['Zaigrajta igro, ki jo eden pozna, drugi pa ne.' => $new, 'Zaigrajta igro.' => 'Zaigrajta igro.', $new => $new] as $before => $after) {
            foreach (['after-dare-2-orbit' => $after, 'after-dare-1-both' => $before] as $key => $expected) { // never another one
                $challenge = $this->tester->grabEntityFromRepository(Challenge::class, ['importKey' => $key]);
                $challenge->setTranslations(['sl' => $before, 'de' => 'Spielt etwas.']);
                $this->tester->flushToDatabase();
                $migration = new Version20261229180000($connection, new NullLogger());
                $migration->up(new Schema());
                foreach ($migration->getSql() as $query) {
                    $connection->executeStatement($query->getStatement(), $query->getParameters(), $query->getTypes());
                }
                $this->tester->clearEntityManager();
                $this->assertEquals(['sl' => $expected, 'de' => 'Spielt etwas.'], $this->tester->grabEntityFromRepository(Challenge::class, ['importKey' => $key])->getTranslations());
            }
        }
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
            $this->assertLessThanOrEqual(Challenge::MAX_LENGTH, mb_strlen($slovenian), $key);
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
