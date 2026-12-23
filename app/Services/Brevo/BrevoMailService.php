<?php

namespace App\Services\Brevo;

use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Sends transactional emails through Brevo SMTP.
 * Adds X-Lead-ID and X-Thread-ID custom headers so inbound webhooks
 * can correlate replies to the correct thread.
 */
class BrevoMailService
{
    private const HOST = 'smtp-relay.brevo.com';

    public function __construct(
        private readonly ?TransportInterface $transport = null,
    ) {}

    /**
     * Send a transactional email and return the Brevo message ID.
     *
     * @throws \RuntimeException On API error.
     */
    public function send(
        string $to,
        string $toName,
        string $subject,
        string $body,
        int $leadId,
        int $threadId,
        string $smtpLogin = '',
        string $smtpKey = '',
        string $fromEmail = '',
        string $fromName = '',
    ): string {
        $replyTo = $this->buildReplyToAddress($threadId);
        $smtpLogin = $smtpLogin ?: (string) config('services.brevo.login_email');
        $smtpKey = $smtpKey ?: (string) config('services.brevo.smtp_key');
        $fromEmail = $fromEmail ?: (string) config('mail.from.address', 'hello@example.com');
        $fromName = $fromName ?: (string) config('mail.from.name', 'AllLeads');

        if (blank($smtpLogin) || blank($smtpKey)) {
            throw new \RuntimeException('Brevo SMTP login email and key are required.');
        }

        $email = (new Email)
            ->from(new Address($fromEmail, $fromName))
            ->to(new Address($to, $toName))
            ->replyTo(new Address($replyTo))
            ->subject($subject)
            ->text($body);
        $email->getHeaders()->addTextHeader('X-Lead-ID', (string) $leadId);
        $email->getHeaders()->addTextHeader('X-Thread-ID', (string) $threadId);

        $transport = $this->transport ?? $this->transport($smtpLogin, $smtpKey);
        $sentMessage = $transport->send($email);

        return $sentMessage?->getMessageId() ?? '';
    }

    public function testConnection(string $smtpLogin, string $smtpKey): void
    {
        $transport = $this->transport($smtpLogin, $smtpKey);

        $transport->start();
        $transport->stop();
    }

    /**
     * Build a reply-to address that encodes the thread ID so inbound parsing
     * can identify the thread without relying on In-Reply-To headers.
     * Format: reply+{threadId}@{inbound_domain}
     */
    private function buildReplyToAddress(int $threadId): string
    {
        $domain = config('services.brevo.inbound_domain', 'inbound.example.com');

        return "reply+{$threadId}@{$domain}";
    }

    private function transport(string $smtpLogin, string $smtpKey): EsmtpTransport
    {
        return (new EsmtpTransport(self::HOST, 587))
            ->setUsername($smtpLogin)
            ->setPassword($smtpKey);
    }
}
