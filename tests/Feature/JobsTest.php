<?php

use App\Ai\Agents\ColdEmailAgent;
use App\Jobs\GenerateColdEmailJob;
use App\Jobs\SendEmailJob;
use App\Livewire\ConversationView;
use App\Models\Business;
use App\Models\EmailDraft;
use App\Models\EmailMessage;
use App\Models\EmailThread;
use App\Models\Lead;
use App\Models\LeadActivity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    set_error_handler(
        fn (int $level): bool => in_array($level, [E_DEPRECATED, E_USER_DEPRECATED], true),
    );
});

afterEach(function (): void {
    restore_error_handler();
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
    fakeBrevoResponse('<msg-123@brevo>');

    $lead = Lead::factory()->create(['email' => 'b@example.com']);
    $thread = EmailThread::factory()->create(['lead_id' => $lead->id]);
    $draft = EmailDraft::factory()->create([
        'lead_id' => $lead->id,
        'thread_id' => $thread->id,
        'subject' => 'Test',
        'body' => 'Body',
        'status' => 'draft',
    ]);

    $admin = actingAsAdmin();

    SendEmailJob::dispatchSync($draft, $admin->id);

    expect($draft->fresh()->status)->toBe('sent');

    expect(LeadActivity::where('lead_id', $lead->id)->where('event', 'email_sent')->exists())->toBeTrue();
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
