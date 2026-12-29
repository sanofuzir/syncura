<?php

declare(strict_types=1);

namespace App\Challenge;

use App\Entity\Challenge;
use App\Enum\ChallengeStage;
use App\Enum\ChallengeType;
use App\Enum\Side;
use App\Repository\ChallengeRepository;
use Doctrine\ORM\EntityManagerInterface;

/** The challenges SynCura starts with. All are switched off until an admin has read them and switches them on. */
final readonly class FirstChallenges
{
    /** Key => [stage, type, difficulty, side, English, Slovenian]. Never change a key: it says which ones are there already. */
    public const LIST = [
        'before-truth-1-both' => [ChallengeStage::BeforeEvent, ChallengeType::Truth, 1, null, 'What are you looking forward to most at this event?', 'Česa se na tem dogodku najbolj veseliš?'],
        'before-truth-1-orbit' => [ChallengeStage::BeforeEvent, ChallengeType::Truth, 1, Side::Orbit, 'What do you like doing most with your friends?', 'Kaj najraje počneš s prijatelji?'],
        'before-truth-2-both' => [ChallengeStage::BeforeEvent, ChallengeType::Truth, 2, null, 'What small thing always makes you smile?', 'Katera majhna stvar te vedno nasmeji?'],
        'before-truth-2-soulmate' => [ChallengeStage::BeforeEvent, ChallengeType::Truth, 2, Side::Soulmate, 'What makes somebody easy to talk to, for you?', 'Zaradi česa se z nekom zlahka pogovarjaš?'],
        'before-truth-3-both' => [ChallengeStage::BeforeEvent, ChallengeType::Truth, 3, null, 'Which question would you like people to ask you more often?', 'Katero vprašanje bi si želel(a) slišati večkrat?'],
        'before-truth-3-orbit' => [ChallengeStage::BeforeEvent, ChallengeType::Truth, 3, Side::Orbit, 'What has a good friend taught you?', 'Česa si se naučil(a) od dobrega prijatelja ali prijateljice?'],
        'before-truth-4-both' => [ChallengeStage::BeforeEvent, ChallengeType::Truth, 4, null, 'What usually keeps you from talking to somebody new?', 'Kaj te navadno zadrži, da ne ogovoriš nekoga novega?'],
        'before-truth-4-soulmate' => [ChallengeStage::BeforeEvent, ChallengeType::Truth, 4, Side::Soulmate, 'What matters more to you in a relationship today than five years ago?', 'Kaj ti je v zvezi danes pomembnejše kot pred petimi leti?'],
        'before-truth-5-both' => [ChallengeStage::BeforeEvent, ChallengeType::Truth, 5, null, 'What would you like people to understand about you sooner?', 'Kaj bi si želel(a), da bi ljudje o tebi prej razumeli?'],
        'before-truth-5-orbit' => [ChallengeStage::BeforeEvent, ChallengeType::Truth, 5, Side::Orbit, 'When did you last feel a little lonely, and what helped?', 'Kdaj si se nazadnje počutil(a) malo osamljeno in kaj ti je pomagalo?'],
        'before-dare-1-both' => [ChallengeStage::BeforeEvent, ChallengeType::Dare, 1, null, 'Think of three simple questions you could ask anybody at the event.', 'Pripravi tri preprosta vprašanja, ki jih lahko na dogodku postaviš komur koli.'],
        'before-dare-1-soulmate' => [ChallengeStage::BeforeEvent, ChallengeType::Dare, 1, Side::Soulmate, 'Wear something you feel good in, not something to impress.', 'Obleci nekaj, v čemer se dobro počutiš, ne nekaj, s čimer bi naredil(a) vtis.'],
        'before-dare-2-both' => [ChallengeStage::BeforeEvent, ChallengeType::Dare, 2, null, 'Smile at three people you don’t know today.', 'Danes se nasmehni trem ljudem, ki jih ne poznaš.'],
        'before-dare-2-orbit' => [ChallengeStage::BeforeEvent, ChallengeType::Dare, 2, Side::Orbit, 'Say hello to an old friend you haven’t heard from for a while.', 'Oglasi se staremu prijatelju ali prijateljici, ki se že nekaj časa ni oglasil(a).'],
        'before-dare-3-both' => [ChallengeStage::BeforeEvent, ChallengeType::Dare, 3, null, 'Find out one interesting thing about the place of the event and keep it for a conversation there.', 'Poišči zanimivost o kraju dogodka in jo prihrani za pogovor tam.'],
        'before-dare-3-soulmate' => [ChallengeStage::BeforeEvent, ChallengeType::Dare, 3, Side::Soulmate, 'Tell a friend out loud what you’re really looking for.', 'Prijatelju ali prijateljici na glas povej, kaj v resnici iščeš.'],
        'before-dare-4-both' => [ChallengeStage::BeforeEvent, ChallengeType::Dare, 4, null, 'Start a short, friendly chat with somebody you don’t know today, for example in a shop.', 'Danes začni kratek, prijazen pogovor z nekom, ki ga ne poznaš, na primer v trgovini.'],
        'before-dare-4-orbit' => [ChallengeStage::BeforeEvent, ChallengeType::Dare, 4, Side::Orbit, 'Invite somebody you know only a little for a walk.', 'Nekoga, ki ga poznaš le malo, povabi na sprehod.'],
        'before-dare-5-both' => [ChallengeStage::BeforeEvent, ChallengeType::Dare, 5, null, 'Tell somebody close to you what makes you a little nervous about meeting new people.', 'Nekomu, ki ti je blizu, povej, kaj te pri spoznavanju novih ljudi malo skrbi.'],
        'before-dare-5-soulmate' => [ChallengeStage::BeforeEvent, ChallengeType::Dare, 5, Side::Soulmate, 'Write down in one sentence what you have to give in a relationship.', 'V enem stavku zapiši, kaj lahko v zvezi daš ti.'],
        'at-truth-1-both' => [ChallengeStage::AtEvent, ChallengeType::Truth, 1, null, 'Ask somebody: what brought you here today?', 'Vprašaj koga: kaj te je danes pripeljalo sem?'],
        'at-truth-1-orbit' => [ChallengeStage::AtEvent, ChallengeType::Truth, 1, Side::Orbit, 'Ask somebody: what do you like doing at weekends?', 'Vprašaj koga: kaj rad(a) počneš ob koncih tedna?'],
        'at-truth-2-both' => [ChallengeStage::AtEvent, ChallengeType::Truth, 2, null, 'Ask somebody what the best part of their week was.', 'Vprašaj koga, kaj je bilo ta teden zanj najlepše.'],
        'at-truth-2-soulmate' => [ChallengeStage::AtEvent, ChallengeType::Truth, 2, Side::Soulmate, 'Ask somebody which place they would go back to at once.', 'Vprašaj koga, v kateri kraj bi se takoj vrnil(a).'],
        'at-truth-3-both' => [ChallengeStage::AtEvent, ChallengeType::Truth, 3, null, 'Tell somebody about something you’ve changed your mind about.', 'Povej komu, glede česa si si v življenju premislil(a).'],
        'at-truth-3-orbit' => [ChallengeStage::AtEvent, ChallengeType::Truth, 3, Side::Orbit, 'Ask somebody how they recognise a good friend.', 'Vprašaj koga, po čem prepozna dobrega prijatelja.'],
        'at-truth-4-both' => [ChallengeStage::AtEvent, ChallengeType::Truth, 4, null, 'Tell somebody about a success of yours that you rarely mention.', 'Povej komu o svojem uspehu, ki ga redko omeniš.'],
        'at-truth-4-soulmate' => [ChallengeStage::AtEvent, ChallengeType::Truth, 4, Side::Soulmate, 'Ask somebody what they find beautiful in everyday life.', 'Vprašaj koga, kaj se mu v vsakdanjem življenju zdi lepo.'],
        'at-truth-5-both' => [ChallengeStage::AtEvent, ChallengeType::Truth, 5, null, 'Tell somebody about a moment that changed you.', 'Povej komu o trenutku, ki te je spremenil.'],
        'at-truth-5-orbit' => [ChallengeStage::AtEvent, ChallengeType::Truth, 5, Side::Orbit, 'Ask somebody what they would try if it couldn’t go wrong.', 'Vprašaj koga, kaj bi poskusil(a), če ne bi moglo iti nič narobe.'],
        'at-dare-1-both' => [ChallengeStage::AtEvent, ChallengeType::Dare, 1, null, 'Say hello to somebody who is standing alone.', 'Pozdravi nekoga, ki stoji sam.'],
        'at-dare-1-soulmate' => [ChallengeStage::AtEvent, ChallengeType::Dare, 1, Side::Soulmate, 'Tell somebody what you like about something they said.', 'Povej komu, kaj ti je bilo všeč v tem, kar je povedal(a).'],
        'at-dare-2-both' => [ChallengeStage::AtEvent, ChallengeType::Dare, 2, null, 'Find somebody who likes the same film, book or music as you.', 'Najdi nekoga, ki mu je všeč isti film, knjiga ali glasba kot tebi.'],
        'at-dare-2-orbit' => [ChallengeStage::AtEvent, ChallengeType::Dare, 2, Side::Orbit, 'Introduce two people who don’t know each other yet.', 'Med seboj predstavi dva človeka, ki se še ne poznata.'],
        'at-dare-3-both' => [ChallengeStage::AtEvent, ChallengeType::Dare, 3, null, 'Learn the names of three new people and use them when you say goodbye.', 'Zapomni si imena treh novih ljudi in jih ob slovesu pokliči po imenu.'],
        'at-dare-3-soulmate' => [ChallengeStage::AtEvent, ChallengeType::Dare, 3, Side::Soulmate, 'Talk to somebody for ten minutes without looking at your phone.', 'Deset minut se z nekom pogovarjaj, ne da bi pogledal(a) na telefon.'],
        'at-dare-4-both' => [ChallengeStage::AtEvent, ChallengeType::Dare, 4, null, 'Ask somebody to teach you something small in two minutes.', 'Prosi koga, naj te v dveh minutah nauči nekaj majhnega.'],
        'at-dare-4-orbit' => [ChallengeStage::AtEvent, ChallengeType::Dare, 4, Side::Orbit, 'Ask three people the same question and tell them what the others said.', 'Trem ljudem postavi isto vprašanje in jim povej, kaj so odgovorili drugi.'],
        'at-dare-5-both' => [ChallengeStage::AtEvent, ChallengeType::Dare, 5, null, 'Tell a small group a short, funny story from your life.', 'Manjši skupini povej kratko in smešno zgodbo iz svojega življenja.'],
        'at-dare-5-soulmate' => [ChallengeStage::AtEvent, ChallengeType::Dare, 5, Side::Soulmate, 'Tell somebody that you enjoyed talking to them, and why.', 'Povej komu, da ti je bil pogovor z njim všeč, in zakaj.'],
        'after-truth-1-both' => [ChallengeStage::AfterMatch, ChallengeType::Truth, 1, null, 'Tell each other your first impression.', 'Povejta si svoj prvi vtis drug o drugem.'],
        'after-truth-1-orbit' => [ChallengeStage::AfterMatch, ChallengeType::Truth, 1, Side::Orbit, 'Tell each other which hobby you would like to try.', 'Povejta si, kateri hobi bi vaju zanimal.'],
        'after-truth-2-both' => [ChallengeStage::AfterMatch, ChallengeType::Truth, 2, null, 'Describe your perfect Sunday to each other.', 'Opišita si svojo popolno nedeljo.'],
        'after-truth-2-soulmate' => [ChallengeStage::AfterMatch, ChallengeType::Truth, 2, Side::Soulmate, 'Tell each other about the best day trip you remember.', 'Povejta si o najlepšem izletu, ki se ga spomnita.'],
        'after-truth-3-both' => [ChallengeStage::AfterMatch, ChallengeType::Truth, 3, null, 'What were you like as children? Tell each other one story.', 'Kakšna sta bila kot otroka? Povejta si vsak eno zgodbo.'],
        'after-truth-3-orbit' => [ChallengeStage::AfterMatch, ChallengeType::Truth, 3, Side::Orbit, 'Tell each other what helps you most on a bad day.', 'Povejta si, kaj vama na slab dan najbolj pomaga.'],
        'after-truth-4-both' => [ChallengeStage::AfterMatch, ChallengeType::Truth, 4, null, 'Tell each other about something hard that you got through.', 'Povejta si o nečem težkem, kar vama je uspelo premagati.'],
        'after-truth-4-soulmate' => [ChallengeStage::AfterMatch, ChallengeType::Truth, 4, Side::Soulmate, 'Tell each other how you notice that somebody cares about you.', 'Povejta si, po čem opazita, da je nekomu mar za vaju.'],
        'after-truth-5-both' => [ChallengeStage::AfterMatch, ChallengeType::Truth, 5, null, 'Tell each other about a dream only a few people know.', 'Zaupajta si sanje, za katere ve le malo ljudi.'],
        'after-truth-5-soulmate' => [ChallengeStage::AfterMatch, ChallengeType::Truth, 5, Side::Soulmate, 'Tell each other what you were a little afraid of before you met.', 'Povejta si, česa vaju je bilo malo strah, preden sta se spoznala.'],
        'after-dare-1-both' => [ChallengeStage::AfterMatch, ChallengeType::Dare, 1, null, 'Walk through a busy park and take turns choosing the way.', 'Sprehodita se po živahnem parku in izmenično izbirajta pot.'],
        'after-dare-1-soulmate' => [ChallengeStage::AfterMatch, ChallengeType::Dare, 1, Side::Soulmate, 'Play each other a song you love.', 'Drug drugemu zavrtita pesem, ki jo imata rada.'],
        'after-dare-2-both' => [ChallengeStage::AfterMatch, ChallengeType::Dare, 2, null, 'Visit a public place in your city where neither of you has been.', 'Obiščita javni kraj v svojem mestu, kjer še nista bila.'],
        'after-dare-2-orbit' => [ChallengeStage::AfterMatch, ChallengeType::Dare, 2, Side::Orbit, 'Play a game that one of you knows and the other doesn’t.', 'Zaigrajta igro, ki jo eden pozna, drugi pa ne.'],
        'after-dare-3-both' => [ChallengeStage::AfterMatch, ChallengeType::Dare, 3, null, 'Learn something new together, for example ten words of a new language.', 'Skupaj se naučita nekaj novega, na primer deset besed novega jezika.'],
        'after-dare-3-soulmate' => [ChallengeStage::AfterMatch, ChallengeType::Dare, 3, Side::Soulmate, 'Plan your next meeting so that each of you adds one small surprise.', 'Naslednje srečanje načrtujta tako, da vsak doda eno majhno presenečenje.'],
        'after-dare-4-both' => [ChallengeStage::AfterMatch, ChallengeType::Dare, 4, null, 'Teach each other something you’re good at.', 'Drug drugega naučita nekaj, kar vama gre dobro.'],
        'after-dare-4-orbit' => [ChallengeStage::AfterMatch, ChallengeType::Dare, 4, Side::Orbit, 'Do a small good deed together, for example tidy up a corner of a park.', 'Skupaj naredita majhno dobro delo, na primer pospravita kotiček v parku.'],
        'after-dare-5-both' => [ChallengeStage::AfterMatch, ChallengeType::Dare, 5, null, 'Try something in a public place that is new for both of you.', 'Na javnem kraju poskusita nekaj, kar je novo za oba.'],
        'after-dare-5-orbit' => [ChallengeStage::AfterMatch, ChallengeType::Dare, 5, Side::Orbit, 'Plan a small event for your friends together.', 'Skupaj pripravita majhen dogodek za svoje prijatelje.'],
    ];

    public function __construct(private ChallengeRepository $challenges, private EntityManagerInterface $entityManager)
    {
    }

    /** Adds only what is missing. Never changes one that is there, because an admin may have edited it. */
    public function import(): int
    {
        $number = 0;
        foreach (self::LIST as $key => [$stage, $type, $difficulty, $side, $english, $slovenian]) {
            if ($this->challenges->count(['importKey' => $key])) {
                continue;
            }
            $challenge = new Challenge();
            $challenge->setImportKey($key);
            $challenge->setStage($stage);
            $challenge->setType($type);
            $challenge->setDifficulty($difficulty);
            $challenge->setSide($side);
            $challenge->setText($english);
            $challenge->setTranslations(['sl' => $slovenian]);
            $this->entityManager->persist($challenge);
            ++$number;
        }
        $this->entityManager->flush();

        return $number;
    }
}
