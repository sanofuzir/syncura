<?php

declare(strict_types=1);

namespace App\Controller\Dev;

use App\Entity\User;
use App\Entity\Verification;
use App\Enum\VerificationStatus;
use App\Security\VerifiedAdultVoter;
use App\Verification\VerificationManager;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\When;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Stands in for the provider's website (App\Verification\FakeVerificationProvider). Only in dev and test. */
#[When('dev')]
#[When('test')]
#[IsGranted('ROLE_USER')]
final class FakeVerificationController extends AbstractController
{
    private const RESULTS = [VerificationStatus::Verified, VerificationStatus::Rejected, VerificationStatus::Expired];

    #[Route('/_dev/verification/{reference}', name: '_dev_verification', methods: ['GET'], env: ['dev', 'test'])]
    public function show(#[MapEntity(mapping: ['reference' => 'reference'])] Verification $verification, #[CurrentUser] User $user): Response
    {
        $this->checkOwner($verification, $user);

        return $this->render('dev/verification.html.twig', ['verification' => $verification, 'results' => self::RESULTS]);
    }

    #[Route('/_dev/verification/{reference}/{result}', name: '_dev_verification_finish', methods: ['POST'], env: ['dev', 'test'])]
    #[IsCsrfTokenValid('fake-verification')]
    public function finish(#[MapEntity(mapping: ['reference' => 'reference'])] Verification $verification, VerificationStatus $result, #[CurrentUser] User $user, VerificationManager $verifications): Response
    {
        $this->checkOwner($verification, $user);
        if (!\in_array($result, self::RESULTS, true)) {
            throw $this->createNotFoundException();
        }
        $verifications->finish($verification, $result);

        return $this->redirectToRoute('app_verification');
    }

    /** The simplest page behind the rule, to try it out. */
    #[Route('/_dev/verified-only', name: '_dev_verified_only', methods: ['GET'], env: ['dev', 'test'])]
    #[IsGranted(VerifiedAdultVoter::VERIFIED_ADULT)]
    public function verifiedOnly(): Response
    {
        return new Response('Only for verified adults.', headers: ['Content-Type' => 'text/plain']);
    }

    private function checkOwner(Verification $verification, User $user): void
    {
        if ($verification->getUser() !== $user) {
            throw $this->createNotFoundException();
        }
    }
}
