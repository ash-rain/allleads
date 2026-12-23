<?php

namespace App\Livewire;

use App\Jobs\RefineDraftJob;
use App\Jobs\SendEmailJob;
use App\Models\EmailDraft;
use App\Models\EmailDraftVersion;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;

class DraftEditor extends Component
{
    // ─── Props ──────────────────────────────────────────────────────────────

    public int $draftId;

    // ─── State ──────────────────────────────────────────────────────────────

    public ?EmailDraft $draft = null;

    public string $subject = '';

    public string $body = '';

    public string $recipientEmail = '';

    public string $senderName = '';

    public string $senderEmail = '';

    public string $refineInput = '';

    public bool $refining = false;

    public bool $sending = false;

    public array $versions = [];

    public ?string $statusMessage = null;

    public string $statusType = 'success'; // 'success' | 'error'

    public int $draftUpdatedAt = 0;

    public bool $awaitingRefine = false;

    // ─── Lifecycle ──────────────────────────────────────────────────────────

    public function mount(int $draftId): void
    {
        $this->draftId = $draftId;
        $this->loadDraft();
    }

    public function loadDraft(): void
    {
        $this->draft = EmailDraft::with([
            'versions',
            'lead.business.integrationSetting',
        ])->findOrFail($this->draftId);
        $this->subject = $this->draft->subject ?? '';
        $this->body = $this->draft->body ?? '';
        $this->recipientEmail = $this->draft->lead?->email ?? '';
        $integration = $this->draft->lead?->business?->integrationSetting;
        $this->senderName = $integration?->brevoSenderName()
            ?? (string) config('mail.from.name');
        $this->senderEmail = $integration?->brevoSenderEmail()
            ?? (string) config('mail.from.address');
        $this->draftUpdatedAt = $this->draft->updated_at?->timestamp ?? 0;
        $this->versions = $this->draft->versions
            ->map(fn (EmailDraftVersion $v) => [
                'version' => $v->version,
                'created_at' => $v->created_at?->diffForHumans(),
            ])
            ->toArray();
    }

    // ─── Editing ────────────────────────────────────────────────────────────

    public function save(): void
    {
        Gate::authorize('update', $this->draft);

        $validated = $this->validate([
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string'],
        ]);

        $this->draft->update([
            'subject' => $validated['subject'],
            'body' => $validated['body'],
        ]);

        $this->flash(__('emails.draft_saved'), 'success');
        $this->dispatch('draft-editor-close');
    }

    // ─── AI Refinement ──────────────────────────────────────────────────────

    public function refine(): void
    {
        Gate::authorize('update', $this->draft);

        $validated = $this->validate([
            'refineInput' => ['required', 'string', 'max:500'],
        ]);

        $this->refining = true;

        RefineDraftJob::dispatch($this->draft, $validated['refineInput'], auth()->id());

        $this->refineInput = '';
        $this->awaitingRefine = true;
        $this->flash(__('ai.refine_dispatched'), 'success');

        // Reset flag; polling will detect completion via updated_at change.
        $this->refining = false;
    }

    // ─── Poll for Refine Completion ─────────────────────────────────────────

    public function pollForRefine(): void
    {
        if (! $this->awaitingRefine) {
            return;
        }

        $draft = EmailDraft::find($this->draftId);

        if (! $draft) {
            return;
        }

        if (($draft->updated_at?->timestamp ?? 0) > $this->draftUpdatedAt) {
            $this->loadDraft();
            $this->awaitingRefine = false;
            $this->dispatch('draft-refined');
            $this->flash(__('ai.refine_complete'), 'success');
        }
    }

    // ─── Version History ────────────────────────────────────────────────────

    public function restoreVersion(int $versionNumber): void
    {
        Gate::authorize('update', $this->draft);

        $this->draft->restoreVersion($versionNumber);
        $this->loadDraft();
        $this->flash(__('emails.draft_version_restored', ['version' => $versionNumber]), 'success');
    }

    // ─── Send ────────────────────────────────────────────────────────────────

    public function send(): void
    {
        Gate::authorize('update', $this->draft);

        if ($this->draft->status === 'sent') {
            $this->flash(__('emails.draft_already_sent'), 'error');

            return;
        }

        $validated = $this->validate([
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string'],
            'recipientEmail' => ['required', 'email', 'max:255'],
        ]);

        $this->draft->update([
            'subject' => $validated['subject'],
            'body' => $validated['body'],
            'status' => 'queued_for_send',
            'error' => null,
        ]);

        $this->sending = true;

        SendEmailJob::dispatch($this->draft, auth()->id(), $validated['recipientEmail']);

        $this->flash(__('emails.draft_queued_for_send'), 'success');
        $this->sending = false;
        $this->dispatch('draft-editor-close');
    }

    // ─── Render ─────────────────────────────────────────────────────────────

    public function render(): View
    {
        return view('livewire.draft-editor');
    }

    // ─── Helpers ─────────────────────────────────────────────────────────────

    private function flash(string $message, string $type = 'success'): void
    {
        $this->statusMessage = $message;
        $this->statusType = $type;
    }
}
