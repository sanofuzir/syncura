<?php

declare(strict_types=1);

namespace App\Mail;

use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\BodyRendererInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Sends every email of the app: rendered now, then queued (messenger.yaml).
 */
final readonly class AppMailer
{
    public function __construct(
        private MailerInterface $mailer,
        private BodyRendererInterface $bodyRenderer,
        private TranslatorInterface $translator,
        #[Autowire('%app.mail_from%')]
        private string $from,
        #[Autowire('%app.name%')]
        private string $fromName,
    ) {
    }

    /** @param array<string, mixed> $context */
    public function send(string $to, string $subject, string $template, array $context = [], ?string $replyTo = null): void
    {
        $email = (new TemplatedEmail())
            ->from(new Address($this->from, $this->fromName))
            ->to($to)
            ->subject($this->translator->trans($subject))
            ->htmlTemplate($template)
            ->context($context);
        if ($replyTo) {
            $email->replyTo($replyTo);
        }
        $this->bodyRenderer->render($email);
        $this->mailer->send($email);
    }
}
