<?php

namespace App\Jobs;

use App\Models\EmailDraft;
use App\Models\EmailMessage;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\User;
use App\Notifications\DraftFailedNotification;
use App\Services\Brevo\BrevoMailService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SendEmailJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 30;

    public function __construct(
        public readonly EmailDraft $draft,
        public readonly int $userId,
        public readonly string $recipientEmail,
    ) {}

    public function handle(BrevoMailService $brevo): void
    {
        if ($this->draft->status === 'sent') {
            return; // idempotent guard
        }

        $thread = $this->draft->thread()
            ->with('lead.business.integrationSetting')
            ->firstOrFail();
        $lead = $thread->lead;

        if (! $lead) {
            $this->fail(new \RuntimeException("Thread #{$thread->id} has no associated lead."));

            return;
        }

        if (! filter_var($this->recipientEmail, FILTER_VALIDATE_EMAIL)) {
            $this->fail(new \RuntimeException('A valid recipient email address is required.'));

            return;
        }

        $integration = $lead->business?->integrationSetting;

        if ($integration && ! $integration->isEnabled('brevo')) {
            $this->fail(new \RuntimeException('Brevo email sending is disabled for this business.'));

            return;
        }

        if (! $integration?->isEmailConfigured()
            && (blank(config('services.brevo.login_email')) || blank(config('services.brevo.smtp_key')))) {
            $this->fail(new \RuntimeException('Brevo is not configured for this business.'));

            return;
        }

        $businessApiKey = (string) ($integration?->apiKeyFor('brevo') ?? '');

        $messageId = $brevo->send(
            to: $this->recipientEmail,
            toName: $lead->title,
            subject: $this->draft->subject,
            body: $this->draft->body,
            leadId: $lead->id,
            threadId: $thread->id,
            smtpLogin: $integration?->brevo_login_email ?? '',
            smtpKey: $businessApiKey,
            fromEmail: $integration?->brevoSenderEmail() ?? '',
            fromName: $integration?->brevoSenderName() ?? '',
        );

        $senderEmail = $integration?->brevoSenderEmail()
            ?? (string) config('mail.from.address');

        DB::transaction(function () use ($lead, $thread, $messageId, $senderEmail): void {
            EmailMessage::updateOrCreate(
                [
                    'thread_id' => $thread->id,
                    'message_id' => $messageId,
                ],
                [
                    'role' => 'outbound',
                    'subject' => $this->draft->subject,
                    'body' => $this->draft->body,
                    'sender' => $senderEmail,
                    'source' => 'brevo',
                    'sent_at' => now(),
                ],
            );

            $this->draft->update(['status' => 'sent']);

            if ($lead->status === Lead::STATUS_NEW) {
                $lead->transitionStatus(Lead::STATUS_CONTACTED, $this->userId);
            }
        });

        LeadActivity::record($lead, 'email_sent', [
            'thread_id' => $thread->id,
            'subject' => $this->draft->subject,
        ], $this->userId);
    }

    public function failed(\Throwable $e): void
    {
        Log::error('SendEmailJob failed', [
            'draft_id' => $this->draft->id,
            'error' => $e->getMessage(),
        ]);

        $this->draft->update(['status' => 'failed', 'error' => $e->getMessage()]);

        $lead = $this->draft->lead;
        if ($lead) {
            LeadActivity::record($lead, 'email_send_failed', [
                'draft_id' => $this->draft->id,
                'error' => $e->getMessage(),
            ], $this->userId);

            User::find($this->userId)?->notify(
                new DraftFailedNotification($lead, $e->getMessage())
            );
        }
    }
}
