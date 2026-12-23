<?php

use App\Ai\Agents\ColdEmailAgent;
use App\Jobs\GenerateColdEmailJob;
use App\Jobs\SendEmailJob;
use App\Livewire\ConversationView;
use App\Livewire\DraftEditor;
use App\Models\Business;
use App\Models\EmailDraft;
use App\Models\EmailMessage;
use App\Models\EmailThread;
use App\Models\IntegrationSetting;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Services\Brevo\BrevoMailService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;

use function Pest\Laravel\mock;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config()->set('services.brevo.login_email', 'platform@example.com');
    config()->set('services.brevo.smtp_key', 'platform-test-key');

    set_error_handler(
        fn (int $level): bool => in_array($level, [E_DEPRECATED, E_USER_DEPRECATED], true),
    );
});

afterEach(function (): void {
    restore_error_handler();
});

it('composes Brevo SMTP messages with thread tracking headers', function (): void {
    config()->set('services.brevo.inbound_domain', 'inbound.example.com');
    $transport = mock(TransportInterface::class);
    $transport->shouldReceive('send')
        ->once()
        ->withArgs(fn (Email $email): bool => $email->getFrom()[0]->getAddress() === 'sales@example.com'
            && $email->getTo()[0]->getAddress() === 'lead@example.com'
            && $email->getReplyTo()[0]->getAddress() === 'reply+42@inbound.example.com'
            && $email->getHeaders()->get('X-Lead-ID')?->getBodyAsString() === '7'
            && $email->getHeaders()->get('X-Thread-ID')?->getBodyAsString() === '42')
        ->andReturnNull();

    (new BrevoMailService($transport))->send(
        to: 'lead@example.com',
        toName: 'Lead',
        subject: 'Hello',
        body: 'Message body',
        leadId: 7,
        threadId: 42,
        smtpLogin: 'owner@example.com',
        smtpKey: 'xsmtpsib-key',
        fromEmail: 'sales@example.com',
        fromName: 'Sales',
    );
});

it('replaces lead conversations with a configure email action when Brevo is unavailable', function (): void {
    config()->set('services.brevo.login_email');
    config()->set('services.brevo.smtp_key');
    actingAsAdmin();
    $business = Business::factory()->create();
    $lead = Lead::factory()->create(['business_id' => $business->id]);
    EmailThread::factory()->create(['lead_id' => $lead->id]);

    Livewire::test(ConversationView::class, ['leadId' => $lead->id])
        ->assertSet('emailConfigured', false)
        ->assertSee(__('emails.configure_email'))
        ->assertSee(__('emails.email_not_configured'))
        ->assertDontSee(__('emails.action_generate'));
});

it('dispatches GenerateColdEmailJob from ConversationView', function (): void {
    Queue::fake();
    actingAsAdmin();

    $lead = Lead::factory()->create(['email' => 'lead@example.com']);
    $thread = EmailThread::factory()->create(['lead_id' => $lead->id]);

    Livewire::test(ConversationView::class, ['leadId' => $lead->id])
        ->call('openGenerateEmail')
        ->call('generateAiDraft');

    Queue::assertPushed(GenerateColdEmailJob::class);
});

it('opens email generation settings in a modal and passes per-email overrides', function (): void {
    Queue::fake();
    actingAsAdmin();

    $business = Business::factory()->create();
    $setting = $business->aiSettingOrCreate();
    $setting->update([
        'language' => 'Bulgarian',
        'tone' => 'professional',
    ]);
    $lead = Lead::factory()->create(['business_id' => $business->id]);

    Livewire::test(ConversationView::class, ['leadId' => $lead->id])
        ->call('openGenerateEmail')
        ->assertSet('showGenerateEmail', true)
        ->assertSet('generationLanguage', 'Bulgarian')
        ->assertSet('generationTone', 'professional')
        ->set('generationLanguage', 'English')
        ->set('generationTone', 'friendly')
        ->call('generateAiDraft')
        ->assertHasNoErrors();

    Queue::assertPushed(
        GenerateColdEmailJob::class,
        fn (GenerateColdEmailJob $job): bool => $job->overrides['language'] === 'English'
            && $job->overrides['tone'] === 'friendly',
    );
    expect($setting->fresh()->language)->toBe('Bulgarian')
        ->and($setting->fresh()->tone)->toBe('professional');
});

it('renders drafts inside expandable conversations with the latest open', function (): void {
    actingAsAdmin();

    $lead = Lead::factory()->create();
    $olderThread = EmailThread::factory()->create([
        'lead_id' => $lead->id,
        'created_at' => now()->subMinute(),
    ]);
    $latestThread = EmailThread::factory()->create([
        'lead_id' => $lead->id,
        'created_at' => now(),
    ]);
    EmailMessage::factory()->create(['thread_id' => $olderThread->id]);
    $draft = EmailDraft::factory()->create([
        'lead_id' => $lead->id,
        'thread_id' => $latestThread->id,
    ]);

    $html = Livewire::test(ConversationView::class, ['leadId' => $lead->id])->html();
    $latestStart = strpos($html, "wire:key=\"conversation-{$latestThread->id}\"");
    $latestEnd = strpos($html, '</details>', $latestStart);
    $olderStart = strpos($html, "wire:key=\"conversation-{$olderThread->id}\"");

    expect($html)->toContain("<details open\n")
        ->and($latestStart)->not->toBeFalse()
        ->and($olderStart)->toBeGreaterThan($latestStart)
        ->and(strpos($html, "wire:key=\"draft-preview-{$draft->id}\"", $latestStart))->toBeLessThan($latestEnd);

    Livewire::test(ConversationView::class, ['leadId' => $lead->id])
        ->call('toggleConversation', $olderThread->id)
        ->assertSet('expandedThreadIds', fn (array $ids): bool => in_array($olderThread->id, $ids, true));
});

it('opens manual email composition as a modal from the top action bar', function (): void {
    actingAsAdmin();
    $lead = Lead::factory()->create();

    Livewire::test(ConversationView::class, ['leadId' => $lead->id])
        ->assertDontSeeHtml('role="dialog"')
        ->call('openManualReply')
        ->assertSet('showManualReply', true)
        ->assertSeeHtml('role="dialog"')
        ->assertSeeHtml('aria-labelledby="send-email-modal-title"');
});

it('GenerateColdEmailJob creates a draft', function (): void {
    ColdEmailAgent::fake([[
        'subject' => 'Quick question about your online presence',
        'body' => 'Hello, I noticed you do not have a website …',
    ]]);

    $business = Business::factory()->create();
    $lead = Lead::factory()->create(['email' => 'a@example.com', 'business_id' => $business->id]);
    $thread = EmailThread::factory()->create(['lead_id' => $lead->id]);

    $admin = actingAsAdmin();

    GenerateColdEmailJob::dispatchSync($lead, $thread, $admin->id);

    expect(EmailDraft::where('lead_id', $lead->id)->count())->toBe(1);
});

it('SendEmailJob marks draft as sent', function (): void {
    mock(BrevoMailService::class)
        ->shouldReceive('send')
        ->once()
        ->andReturn('<msg-123@brevo>');

    $lead = Lead::factory()->create([
        'email' => 'b@example.com',
        'status' => Lead::STATUS_NEW,
    ]);
    $thread = EmailThread::factory()->create(['lead_id' => $lead->id]);
    $draft = EmailDraft::factory()->create([
        'lead_id' => $lead->id,
        'thread_id' => $thread->id,
        'subject' => 'Test',
        'body' => 'Body',
        'status' => 'draft',
    ]);

    $admin = actingAsAdmin();

    SendEmailJob::dispatchSync($draft, $admin->id, 'b@example.com');

    expect($draft->fresh()->status)->toBe('sent')
        ->and($lead->fresh()->status)->toBe(Lead::STATUS_CONTACTED)
        ->and(EmailMessage::where([
            'thread_id' => $thread->id,
            'role' => 'outbound',
            'message_id' => '<msg-123@brevo>',
        ])->exists())->toBeTrue();

    $activity = LeadActivity::where('lead_id', $lead->id)
        ->where('event', 'email_sent')
        ->sole();

    expect($activity->created_by)->toBe($admin->id);

    $statusActivity = LeadActivity::where('lead_id', $lead->id)
        ->where('event', 'status_changed')
        ->sole();

    expect($statusActivity->payload)->toBe([
        'from' => Lead::STATUS_NEW,
        'to' => Lead::STATUS_CONTACTED,
    ])->and($statusActivity->created_by)->toBe($admin->id);

    Livewire::test(ConversationView::class, ['leadId' => $lead->id])
        ->assertSee('Test')
        ->assertSee('Body')
        ->assertSeeHtml("wire:key=\"draft-preview-{$draft->id}\"")
        ->assertSee(__('emails.draft_status_sent'));
});

it('does not change an advanced lead status after sending', function (string $status): void {
    mock(BrevoMailService::class)
        ->shouldReceive('send')
        ->once()
        ->andReturn('<msg-advanced@brevo>');

    $lead = Lead::factory()->create(['status' => $status]);
    $thread = EmailThread::factory()->create(['lead_id' => $lead->id]);
    $draft = EmailDraft::factory()->create([
        'lead_id' => $lead->id,
        'thread_id' => $thread->id,
    ]);

    SendEmailJob::dispatchSync($draft, actingAsAdmin()->id, 'lead@example.com');

    expect($lead->fresh()->status)->toBe($status)
        ->and(LeadActivity::where('lead_id', $lead->id)
            ->where('event', 'status_changed')
            ->exists())->toBeFalse();
})->with([
    Lead::STATUS_CONTACTED,
    Lead::STATUS_REPLIED,
    Lead::STATUS_CLOSED,
    Lead::STATUS_DISQUALIFIED,
]);

it('uses the business Brevo key when sending', function (): void {
    $admin = actingAsAdmin();
    $business = Business::factory()->create();
    IntegrationSetting::create([
        'business_id' => $business->id,
        'brevo_smtp_key' => 'xsmtpsib-business-key',
        'brevo_login_email' => 'owner@acme.test',
        'brevo_sender_name' => 'Acme Sales',
        'brevo_sender_email' => 'sales@acme.test',
    ]);
    $lead = Lead::factory()->create([
        'business_id' => $business->id,
        'email' => 'lead@example.com',
    ]);
    $thread = EmailThread::factory()->create(['lead_id' => $lead->id]);
    $draft = EmailDraft::factory()->create([
        'lead_id' => $lead->id,
        'thread_id' => $thread->id,
    ]);
    mock(BrevoMailService::class)
        ->shouldReceive('send')
        ->once()
        ->withArgs(fn (
            string $to,
            string $toName,
            string $subject,
            string $body,
            int $leadId,
            int $threadId,
            string $smtpLogin,
            string $smtpKey,
            string $fromEmail,
            string $fromName,
        ): bool => $to === 'recipient@example.com'
            && $smtpLogin === 'owner@acme.test'
            && $smtpKey === 'xsmtpsib-business-key'
            && $fromEmail === 'sales@acme.test'
            && $fromName === 'Acme Sales')
        ->andReturn('<business-key-msg>');

    SendEmailJob::dispatchSync($draft, $admin->id, 'recipient@example.com');

    expect(EmailMessage::where('thread_id', $thread->id)->sole()->sender)
        ->toBe('sales@acme.test');
});

it('fails sending when Brevo is disabled for the business', function (): void {
    $admin = actingAsAdmin();
    $business = Business::factory()->create();
    IntegrationSetting::create([
        'business_id' => $business->id,
        'brevo_enabled' => false,
    ]);
    $lead = Lead::factory()->create(['business_id' => $business->id]);
    $thread = EmailThread::factory()->create(['lead_id' => $lead->id]);
    $draft = EmailDraft::factory()->create([
        'lead_id' => $lead->id,
        'thread_id' => $thread->id,
    ]);

    SendEmailJob::dispatchSync($draft, $admin->id, 'recipient@example.com');

    expect($draft->fresh()->status)->toBe('failed')
        ->and($draft->fresh()->error)->toContain('disabled')
        ->and($lead->fresh()->status)->toBe(Lead::STATUS_NEW);
});

// ─── ConversationView: deleteDraft ───────────────────────────────────────────

it('admin can delete a draft via ConversationView', function (): void {
    actingAsAdmin();

    $lead = Lead::factory()->create();
    $thread = EmailThread::factory()->create(['lead_id' => $lead->id]);
    $draft = EmailDraft::factory()->create([
        'lead_id' => $lead->id,
        'thread_id' => $thread->id,
    ]);

    Livewire::test(ConversationView::class, ['leadId' => $lead->id])
        ->call('deleteDraft', $draft->id)
        ->assertHasNoErrors();

    expect(EmailDraft::withTrashed()->find($draft->id)->deleted_at)->not->toBeNull();
    expect(EmailDraft::find($draft->id))->toBeNull();
});

it('deleteDraft closes the draft editor when the open draft is deleted', function (): void {
    actingAsAdmin();

    $lead = Lead::factory()->create();
    $thread = EmailThread::factory()->create(['lead_id' => $lead->id]);
    $draft = EmailDraft::factory()->create([
        'lead_id' => $lead->id,
        'thread_id' => $thread->id,
    ]);

    Livewire::test(ConversationView::class, ['leadId' => $lead->id])
        ->call('openDraftEditor', $draft->id)
        ->assertSet('showDraftEditor', true)
        ->assertSet('selectedDraftId', $draft->id)
        ->call('deleteDraft', $draft->id)
        ->assertSet('showDraftEditor', false)
        ->assertSet('selectedDraftId', null);
});

it('does not display empty conversations', function (): void {
    actingAsAdmin();

    $lead = Lead::factory()->create();
    $emptyThread = EmailThread::factory()->create(['lead_id' => $lead->id]);

    Livewire::test(ConversationView::class, ['leadId' => $lead->id])
        ->assertDontSee("conversation-{$emptyThread->id}");
});

it('deletes an empty conversation after deleting its last draft', function (): void {
    actingAsAdmin();

    $lead = Lead::factory()->create();
    $thread = EmailThread::factory()->create(['lead_id' => $lead->id]);
    $draft = EmailDraft::factory()->create([
        'lead_id' => $lead->id,
        'thread_id' => $thread->id,
    ]);

    Livewire::test(ConversationView::class, ['leadId' => $lead->id])
        ->call('deleteDraft', $draft->id)
        ->assertHasNoErrors();

    expect(EmailThread::find($thread->id))->toBeNull();
});

it('keeps a conversation with messages after deleting its draft', function (): void {
    actingAsAdmin();

    $lead = Lead::factory()->create();
    $thread = EmailThread::factory()->create(['lead_id' => $lead->id]);
    EmailMessage::factory()->create(['thread_id' => $thread->id]);
    $draft = EmailDraft::factory()->create([
        'lead_id' => $lead->id,
        'thread_id' => $thread->id,
    ]);

    Livewire::test(ConversationView::class, ['leadId' => $lead->id])
        ->call('deleteDraft', $draft->id)
        ->assertHasNoErrors();

    expect(EmailThread::find($thread->id))->not->toBeNull();
});

it('shows a failed draft and its error inside its conversation', function (): void {
    actingAsAdmin();

    $lead = Lead::factory()->create();
    $thread = EmailThread::factory()->create(['lead_id' => $lead->id]);
    $draft = EmailDraft::factory()->failed('Mailbox rejected the message')->create([
        'lead_id' => $lead->id,
        'thread_id' => $thread->id,
        'subject' => 'Failed campaign email',
    ]);

    Livewire::test(ConversationView::class, ['leadId' => $lead->id])
        ->assertSee('Failed campaign email')
        ->assertSee('Mailbox rejected the message')
        ->assertSeeHtml("wire:key=\"draft-preview-{$draft->id}\"");
});

it('requeues a failed draft and clears its error when sending again', function (): void {
    Queue::fake();
    actingAsAdmin();

    $lead = Lead::factory()->create();
    $thread = EmailThread::factory()->create(['lead_id' => $lead->id]);
    $draft = EmailDraft::factory()->failed('Mailbox rejected the message')->create([
        'lead_id' => $lead->id,
        'thread_id' => $thread->id,
    ]);

    Livewire::test(DraftEditor::class, ['draftId' => $draft->id])
        ->set('recipientEmail', 'custom@example.com')
        ->call('send')
        ->assertHasNoErrors()
        ->assertDispatched('draft-editor-close');

    expect($draft->fresh()->status)->toBe('queued_for_send')
        ->and($draft->fresh()->error)->toBeNull();
    Queue::assertPushed(SendEmailJob::class);
});

it('uses a custom recipient for each draft send without changing the lead', function (): void {
    Queue::fake();
    actingAsAdmin();
    $lead = Lead::factory()->create(['email' => 'lead@example.com']);
    $thread = EmailThread::factory()->create(['lead_id' => $lead->id]);
    $draft = EmailDraft::factory()->create([
        'lead_id' => $lead->id,
        'thread_id' => $thread->id,
    ]);

    Livewire::test(DraftEditor::class, ['draftId' => $draft->id])
        ->assertSet('recipientEmail', 'lead@example.com')
        ->set('recipientEmail', 'other@example.com')
        ->call('send')
        ->assertHasNoErrors();

    Queue::assertPushed(
        SendEmailJob::class,
        fn (SendEmailJob $job): bool => $job->recipientEmail === 'other@example.com',
    );
    expect($lead->fresh()->email)->toBe('lead@example.com');
});

it('requires a valid recipient before sending a draft', function (): void {
    Queue::fake();
    actingAsAdmin();
    $lead = Lead::factory()->create(['email' => null]);
    $thread = EmailThread::factory()->create(['lead_id' => $lead->id]);
    $draft = EmailDraft::factory()->create([
        'lead_id' => $lead->id,
        'thread_id' => $thread->id,
    ]);

    Livewire::test(DraftEditor::class, ['draftId' => $draft->id])
        ->set('recipientEmail', 'not-an-email')
        ->call('send')
        ->assertHasErrors(['recipientEmail' => 'email']);

    Queue::assertNothingPushed();
});
