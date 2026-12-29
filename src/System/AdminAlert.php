<?php

declare(strict_types=1);

namespace App\System;

use App\Log\PersonalDataRemover;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Tells the admin by email that something is broken: every problem at most once an hour, without personal data. It is sent
 * directly and remembered in a file, so it also works when the queue or the database is the problem.
 */
final class AdminAlert
{
    private const QUIET = '-1 hour';

    private bool $sending = false;

    public function __construct(
        private readonly TransportInterface $transport,
        private readonly CacheItemPoolInterface $cache,
        private readonly ClockInterface $clock,
        #[Autowire('%app.alert_email%')]
        private readonly string $to,
        #[Autowire('%app.mail_from%')]
        private readonly string $from,
        #[Autowire('%app.name%')]
        private readonly string $name,
    ) {
    }

    /** @param string $problem the same text for the same problem; numbers in it don't make it a new one */
    public function send(string $problem, string $details = ''): void
    {
        if ('' === $this->to || $this->sending) {
            return;
        }
        $this->sending = true;
        try {
            $problem = PersonalDataRemover::clean($problem);
            $now = $this->clock->now();
            $item = $this->cache->getItem('admin_alert_'.hash('xxh128', (string) preg_replace('/\d+/', '#', $problem)));
            if ($item->isHit() && $item->get() > $now->modify(self::QUIET)) {
                return;
            }
            $this->cache->save($item->set($now)->expiresAfter(7200));
            $this->transport->send((new Email())
                ->from(new Address($this->from, $this->name))
                ->to($this->to)
                ->subject($this->name.': '.mb_substr((string) preg_replace('/\s+/', ' ', $problem), 0, 120))
                ->text(implode("\n\n", array_filter([$problem, PersonalDataRemover::clean($details), 'The same problem is not sent again for an hour. More: the admin area, System, and the log.']))));
        } catch (\Throwable) {
            // The alert must never be the next error.
        } finally {
            $this->sending = false;
        }
    }
}
