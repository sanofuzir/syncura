<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Mail\AppMailer;
use App\Message\CityOpened;
use App\Repository\CityRepository;
use App\Repository\ProfileRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

#[AsMessageHandler]
final readonly class CityOpenedHandler
{
    public function __construct(
        private CityRepository $cities,
        private ProfileRepository $profiles,
        private AppMailer $mailer,
        private UrlGeneratorInterface $urls,
        private TranslatorInterface $translator,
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
                $this->mailer->send($profile->getUser()->getEmail(), $this->translator->trans('SynCura is open in {city}', ['{city}' => $city->getName()]), 'email/city_opened.html.twig', [
                    'city' => $city->getName(),
                    'link' => $this->urls->generate('app_dashboard', [], UrlGeneratorInterface::ABSOLUTE_URL),
                ]);
            }
            // One by one, so a retry doesn't write to the same people again.
            $this->entityManager->flush();
        }
    }
}
