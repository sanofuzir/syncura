<?php

declare(strict_types=1);

namespace App\Mail;

use App\Entity\User;
use App\Locale\Locales;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\BodyRendererInterface;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Contracts\Translation\TranslatableInterface;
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
        private LocaleSwitcher $switcher,
        #[Autowire('%app.mail_from%')]
        private string $from,
        #[Autowire('%app.name%')]
        private string $fromName,
    ) {
    }

    /**
     * In the language of the user, or in this one: null is the language of the page.
     *
     * @param array<string, mixed> $context
     */
    public function send(User|string $to, string|TranslatableInterface $subject, string $template, array $context = [], ?string $replyTo = null, ?string $locale = null): void
    {
        if ($to instanceof User) {
            $locale = $to->getLocale() ?? Locales::DEFAULT;
            $to = $to->getEmail();
        }
        $this->switcher->runWithLocale($locale ?? $this->switcher->getLocale(), fn () => $this->sendNow($to, $subject, $template, $context, $replyTo));
    }

    /** @param array<string, mixed> $context */
    private function sendNow(string $to, string|TranslatableInterface $subject, string $template, array $context, ?string $replyTo): void
    {
        $email = (new TemplatedEmail())
            ->from(new Address($this->from, $this->fromName))
            ->to($to)
            ->subject(\is_string($subject) ? $this->translator->trans($subject) : $subject->trans($this->translator))
            ->htmlTemplate($template)
            ->context($context);
        if ($replyTo) {
            $email->replyTo($replyTo);
        }
        $this->bodyRenderer->render($email);
        $this->mailer->send($email);
    }
}
