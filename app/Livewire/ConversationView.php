<?php

namespace App\Livewire;

use App\Filament\Pages\Integrations;
use App\Jobs\GenerateColdEmailJob;
use App\Models\EmailCampaign;
use App\Models\EmailDraft;
use App\Models\EmailMessage;
use App\Models\EmailThread;
use App\Models\Lead;
use Filament\Notifications\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Component;

class ConversationView extends Component
{
    public int $leadId;

    public bool $showDraftEditor = false;

    public ?int $selectedDraftId = null;

    public bool $showManualReply = false;

    public bool $showGenerateEmail = false;

    public ?int $selectedCampaignId = null;

    public string $generationLanguage = '';

    public string $generationTone = '';

    public string $generationLength = '';

    public string $generationPersonalisation = '';

    public string $generationOpenerStyle = '';

    public bool $generationIncludeCta = true;

    public bool $generationIncludePs = false;

    public string $manualReplyBody = '';

    public string $manualReplySubject = '';

    public int $awaitingDraftSince = 0;

    public bool $emailConfigured = false;

    public string $emailConfigurationUrl = '';

    /** @var array<int> */
    public array $expandedThreadIds = [];

    public function mount(int $leadId): void
    {
        $this->leadId = $leadId;
        $this->loadEmailConfiguration();
        $this->expandedThreadIds = EmailThread::query()
            ->where('lead_id', $leadId)
            ->latest()
            ->limit(1)
            ->pluck('id')
            ->all();
    }

    public function openDraftEditor(int $draftId): void
    {
        $this->ensureEmailConfigured();

        $this->selectedDraftId = $draftId;
        $this->showDraftEditor = true;
        $this->showManualReply = false;
    }

    public function closeDraftEditor(): void
    {
        $this->showDraftEditor = false;
        $this->selectedDraftId = null;
    }

    public function toggleConversation(int $threadId): void
    {
        if (in_array($threadId, $this->expandedThreadIds, true)) {
            $this->expandedThreadIds = array_values(array_diff($this->expandedThreadIds, [$threadId]));

            return;
        }

        $this->expandedThreadIds[] = $threadId;
    }

    public function openManualReply(): void
    {
        $this->ensureEmailConfigured();

        $this->showManualReply = true;
        $this->showGenerateEmail = false;
        $this->showDraftEditor = false;
    }

    public function openGenerateEmail(): void
    {
        $this->ensureEmailConfigured();

        $lead = Lead::with('business.aiSetting')->findOrFail($this->leadId);
        $setting = $lead->business?->aiSettingOrCreate();

        $this->generationLanguage = $setting?->language ?? 'English';
        $this->generationTone = $setting?->tone ?? 'professional';
        $this->generationLength = $setting?->length ?? 'medium';
        $this->generationPersonalisation = $setting?->personalisation ?? 'medium';
        $this->generationOpenerStyle = $setting?->opener_style ?? 'question';
        $this->generationIncludeCta = $setting?->include_cta ?? true;
        $this->generationIncludePs = $setting?->include_ps ?? false;
        $this->showGenerateEmail = true;
        $this->showManualReply = false;
        $this->showDraftEditor = false;
    }

    public function saveManualReply(): void
    {
        $this->ensureEmailConfigured();

        $lead = Lead::findOrFail($this->leadId);

        $this->validate([
            'manualReplyBody' => 'required|string|min:1',
            'manualReplySubject' => 'nullable|string|max:255',
            'selectedCampaignId' => [
                'nullable',
                'integer',
                Rule::exists('email_campaigns', 'id')
                    ->where('business_id', $lead->business_id),
            ],
        ]);

        DB::transaction(function (): void {
            $thread = EmailThread::create([
                'lead_id' => $this->leadId,
                'campaign_id' => $this->selectedCampaignId,
                'status' => 'open',
                'thread_key' => 'manual-'.Str::uuid(),
            ]);

            EmailMessage::create([
                'thread_id' => $thread->id,
                'role' => 'outbound',
                'subject' => $this->manualReplySubject,
                'body' => $this->manualReplyBody,
                'sender' => Auth::user()->email ?? '',
                'source' => 'manual',
                'sent_at' => now(),
            ]);
        });

        $this->reset(['manualReplyBody', 'manualReplySubject', 'selectedCampaignId', 'showManualReply']);
    }

    public function deleteDraft(int $draftId): void
    {
        $this->ensureEmailConfigured();

        $draft = EmailDraft::with('thread')->findOrFail($draftId);
        Gate::authorize('delete', $draft);

        $thread = $draft->thread;
        $draft->delete();
        $this->deleteThreadIfEmpty($thread);

        if ($this->selectedDraftId === $draftId) {
            $this->showDraftEditor = false;
            $this->selectedDraftId = null;
        }

        Notification::make()
            ->title(__('emails.draft_deleted'))
            ->success()
            ->send();
    }

    public function generateAiDraft(): void
    {
        $this->ensureEmailConfigured();

        $lead = Lead::findOrFail($this->leadId);
        $validated = $this->validate([
            'selectedCampaignId' => [
                'nullable',
                'integer',
                Rule::exists('email_campaigns', 'id')
                    ->where('business_id', $lead->business_id),
            ],
            'generationLanguage' => ['required', Rule::in(['English', 'Bulgarian', 'German', 'French', 'Spanish'])],
            'generationTone' => ['required', Rule::in(['professional', 'friendly', 'casual', 'formal'])],
            'generationLength' => ['required', Rule::in(['short', 'medium', 'long'])],
            'generationPersonalisation' => ['required', Rule::in(['low', 'medium', 'high'])],
            'generationOpenerStyle' => ['required', Rule::in(['question', 'compliment', 'observation', 'direct'])],
            'generationIncludeCta' => ['required', 'boolean'],
            'generationIncludePs' => ['required', 'boolean'],
        ]);

        $thread = EmailThread::create([
            'lead_id' => $this->leadId,
            'campaign_id' => $this->selectedCampaignId,
            'status' => 'open',
            'thread_key' => 'ai-'.Str::uuid(),
        ]);

        GenerateColdEmailJob::dispatch($lead, $thread, Auth::id(), [
            'language' => $validated['generationLanguage'],
            'tone' => $validated['generationTone'],
            'length' => $validated['generationLength'],
            'personalisation' => $validated['generationPersonalisation'],
            'opener_style' => $validated['generationOpenerStyle'],
            'include_cta' => $validated['generationIncludeCta'],
            'include_ps' => $validated['generationIncludePs'],
        ]);

        $this->awaitingDraftSince = now()->timestamp;
        $this->reset(['selectedCampaignId', 'showGenerateEmail']);

        Notification::make()
            ->title(__('emails.action_generate'))
            ->body(__('emails.generate_queued'))
            ->info()
            ->send();
    }

    public function render(): View
    {
        $this->loadEmailConfiguration();

        $businessId = Lead::whereKey($this->leadId)->value('business_id');
        $campaigns = EmailCampaign::query()
            ->where('business_id', $businessId)
            ->orderBy('name')
            ->get(['id', 'name']);

        $threads = EmailThread::query()
            ->where('lead_id', $this->leadId)
            ->where(fn ($query) => $query
                ->has('messages')
                ->orWhereHas('drafts', fn ($query) => $query
                    ->whereIn('status', ['draft', 'queued_for_send', 'sent', 'failed'])))
            ->with([
                'campaign',
                'messages' => fn ($q) => $q->orderBy('created_at'),
            ])
            ->orderByDesc('created_at')
            ->get();

        $drafts = EmailDraft::query()
            ->where('lead_id', $this->leadId)
            ->whereIn('status', ['draft', 'queued_for_send', 'sent', 'failed'])
            ->with('versions')
            ->latest()
            ->get();
        $draftsByThread = $drafts->whereNotNull('thread_id')->groupBy('thread_id');
        $unthreadedDrafts = $drafts->whereNull('thread_id');

        // Reset the generating spinner once a new draft appears or the wait has exceeded 5 minutes.
        if ($this->awaitingDraftSince > 0) {
            $since = Carbon::createFromTimestamp($this->awaitingDraftSince);
            $newDraftArrived = $drafts->where('created_at', '>=', $since)->isNotEmpty();
            $timedOut = now()->diffInSeconds($since) > 300;

            if ($newDraftArrived || $timedOut) {
                $this->awaitingDraftSince = 0;
            }
        }

        return view('livewire.conversation-view', [
            'threads' => $threads,
            'drafts' => $drafts,
            'draftsByThread' => $draftsByThread,
            'unthreadedDrafts' => $unthreadedDrafts,
            'campaigns' => $campaigns,
            'generating' => $this->awaitingDraftSince > 0,
        ]);
    }

    private function deleteThreadIfEmpty(?EmailThread $thread): void
    {
        if (
            $thread
            && ! $thread->messages()->exists()
            && ! $thread->drafts()->exists()
        ) {
            $thread->delete();
        }
    }

    private function loadEmailConfiguration(): void
    {
        $lead = Lead::with('business.integrationSetting')->findOrFail($this->leadId);
        $business = $lead->business;
        $setting = $business?->integrationSetting;

        $this->emailConfigured = $setting
            ? $setting->isEmailConfigured()
            : filled(config('services.brevo.login_email'))
                && filled(config('services.brevo.smtp_key'));
        $this->emailConfigurationUrl = $business
            ? Integrations::getUrl(tenant: $business)
            : '';
    }

    private function ensureEmailConfigured(): void
    {
        $this->loadEmailConfiguration();

        abort_unless($this->emailConfigured, 403, __('emails.email_not_configured'));
    }
}
