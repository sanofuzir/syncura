<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Locale\Locales;
use App\Mail\AppMailer;
use App\Message\CityOpened;
use App\Repository\CityRepository;
use App\Repository\ProfileRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Translation\TranslatableMessage;

#[AsMessageHandler]
final readonly class CityOpenedHandler
{
    public function __construct(
        private CityRepository $cities,
        private ProfileRepository $profiles,
        private AppMailer $mailer,
        private UrlGeneratorInterface $urls,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function __invoke(CityOpened $message): void
    {
        $city = $this->cities->find($message->cityId);
        if (!$city?->isOpen()) {
            return; // closed again in the meantime
        }
        foreach ($this->profiles->findWaitingFor($city) as $profile) {
            $profile->cityOpened();
            if (!$profile->getUser()->isBlocked()) {
                $user = $profile->getUser();
                $this->mailer->send($user, new TranslatableMessage('SynCura is open in {city}', ['{city}' => $city->getNameIn($user->getLocale() ?? Locales::DEFAULT)]), 'email/city_opened.html.twig', [
                    'city' => $city,
                    'link' => $this->urls->generate('app_dashboard', [], UrlGeneratorInterface::ABSOLUTE_URL),
                ]);
            }
            // One by one, so a retry doesn't write to the same people again.
            $this->entityManager->flush();
        }
    }
}
