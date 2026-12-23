<div class="space-y-6" wire:poll.5s>
    @if ($emailConfigured)

    {{-- ─── Compose actions ─────────────────────────────────────────────────── --}}
    <div
        class="flex flex-wrap items-end gap-3 rounded-2xl border border-gray-200 bg-gray-50 px-5 py-3 dark:border-gray-700 dark:bg-gray-800/60">
        <button wire:click="openManualReply"
            class="inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 shadow-sm hover:bg-gray-50 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 dark:hover:bg-gray-600">
            <svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor">
                <path d="M3 4a2 2 0 0 0-2 2v1.161l8.441 4.221a1.25 1.25 0 0 0 1.118 0L19 7.162V6a2 2 0 0 0-2-2H3Z" />
                <path
                    d="m19 8.839-7.77 3.885a2.75 2.75 0 0 1-2.46 0L1 8.839V14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V8.839Z" />
            </svg>
            {{ __('emails.action_send') }}
        </button>
        <button wire:click="openGenerateEmail"
            class="inline-flex items-center gap-2 rounded-lg bg-brand-orange px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:opacity-90 disabled:opacity-50">
            <svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg"
                viewBox="0 0 20 20" fill="currentColor">
                <path
                    d="M15.98 1.804a1 1 0 0 0-1.96 0l-.24 1.192a1 1 0 0 1-.784.785l-1.192.238a1 1 0 0 0 0 1.962l1.192.238a1 1 0 0 1 .785.785l.238 1.192a1 1 0 0 0 1.962 0l.238-1.192a1 1 0 0 1 .785-.785l1.192-.238a1 1 0 0 0 0-1.962l-1.192-.238a1 1 0 0 1-.785-.785l-.238-1.192ZM6.949 5.684a1 1 0 0 0-1.898 0l-.683 2.051a1 1 0 0 1-.633.633l-2.051.683a1 1 0 0 0 0 1.898l2.051.684a1 1 0 0 1 .633.632l.683 2.051a1 1 0 0 0 1.898 0l.683-2.051a1 1 0 0 1 .633-.633l2.051-.683a1 1 0 0 0 0-1.898l-2.051-.683a1 1 0 0 1-.633-.633L6.95 5.684ZM13.949 13.684a1 1 0 0 0-1.898 0l-.184.551a1 1 0 0 1-.632.633l-.551.183a1 1 0 0 0 0 1.898l.551.183a1 1 0 0 1 .633.633l.183.551a1 1 0 0 0 1.898 0l.184-.551a1 1 0 0 1 .632-.633l.551-.183a1 1 0 0 0 0-1.898l-.551-.184a1 1 0 0 1-.633-.632l-.183-.551Z" />
            </svg>
            <span>{{ __('emails.action_generate') }}</span>
        </button>
    </div>

    {{-- ─── Threads ─────────────────────────────────────────────────────────── --}}
    @forelse ($threads as $thread)
        @php
            $threadDrafts = $draftsByThread->get($thread->id, collect());
        @endphp
        <details {{ in_array($thread->id, $expandedThreadIds, true) ? 'open' : '' }}
            wire:key="conversation-{{ $thread->id }}"
            class="group overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-900">

            {{-- Thread header --}}
            <summary wire:click.prevent="toggleConversation({{ $thread->id }})"
                class="flex cursor-pointer list-none items-center gap-3 bg-gray-50 px-5 py-3 marker:content-none dark:bg-gray-800">
                <div
                    class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-primary-100 dark:bg-primary-900">
                    <svg class="h-4 w-4 text-primary-600 dark:text-primary-400" xmlns="http://www.w3.org/2000/svg"
                        viewBox="0 0 20 20" fill="currentColor">
                        <path
                            d="M3 4a2 2 0 0 0-2 2v1.161l8.441 4.221a1.25 1.25 0 0 0 1.118 0L19 7.162V6a2 2 0 0 0-2-2H3Z" />
                        <path
                            d="m19 8.839-7.77 3.885a2.75 2.75 0 0 1-2.46 0L1 8.839V14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V8.839Z" />
                    </svg>
                </div>
                <div class="min-w-0 flex-1">
                    <span class="text-sm font-semibold text-gray-800 dark:text-gray-100">
                        {{ __('emails.thread_resource_label') }} #{{ $thread->id }}
                    </span>
                    <span class="ml-2 text-xs text-gray-400">
                        {{ $thread->messages->count() }} {{ Str::plural('message', $thread->messages->count()) }}
                    </span>
                    @if ($thread->campaign)
                        <span
                            class="mt-1 block truncate text-xs text-primary-600 dark:text-primary-400">
                            {{ $thread->campaign->name }}
                        </span>
                    @endif
                </div>
                <span @class([
                    'shrink-0 rounded-full px-2.5 py-0.5 text-xs font-semibold',
                    'bg-yellow-100 text-yellow-700 dark:bg-yellow-900/40 dark:text-yellow-300' =>
                        $thread->status === 'replied',
                    'bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-300' =>
                        $thread->status === 'closed',
                    'bg-blue-100 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300' => !in_array(
                        $thread->status,
                        ['replied', 'closed']),
                ])>
                    {{ __('emails.thread_status_' . $thread->status) }}
                </span>
                <svg class="h-4 w-4 shrink-0 text-gray-400 transition-transform group-open:rotate-180"
                    xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor">
                    <path fill-rule="evenodd"
                        d="M5.22 7.22a.75.75 0 0 1 1.06 0L10 10.94l3.72-3.72a.75.75 0 1 1 1.06 1.06l-4.25 4.25a.75.75 0 0 1-1.06 0L5.22 8.28a.75.75 0 0 1 0-1.06Z"
                        clip-rule="evenodd" />
                </svg>
            </summary>

            {{-- Messages --}}
            <div class="divide-y divide-gray-100 border-t border-gray-100 dark:divide-gray-700/60 dark:border-gray-700">
                @foreach ($thread->messages as $message)
                    @php $isOut = $message->role === 'outbound'; @endphp
                    <div @class([
                        'group relative px-5 py-4 transition-colors',
                        'border-l-4 border-primary-400 bg-primary-50/60 dark:bg-primary-900/10' => $isOut,
                        'hover:bg-gray-50 dark:hover:bg-gray-800/50' => !$isOut,
                    ])>
                        {{-- Sender row --}}
                        <div class="mb-3 flex items-start gap-3">
                            {{-- Avatar --}}
                            @php
                                $initials = strtoupper(substr($message->sender, 0, 1));
                                $avatarColor = $isOut
                                    ? 'bg-primary-500 text-white'
                                    : 'bg-gray-300 text-gray-700 dark:bg-gray-600 dark:text-gray-200';
                            @endphp
                            <div @class([
                                'flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-xs font-bold',
                                $avatarColor,
                            ])>
                                {{ $initials }}
                            </div>

                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-baseline gap-x-2 gap-y-0.5">
                                    <span class="text-sm font-semibold text-gray-800 dark:text-gray-100">
                                        {{ $isOut ? __('emails.message_role_outbound') : __('emails.message_role_inbound') }}
                                    </span>
                                    <span class="truncate text-xs text-gray-400">{{ $message->sender }}</span>
                                    <span class="ml-auto shrink-0 text-xs text-gray-400">
                                        {{ $message->sent_at?->diffForHumans() }}
                                    </span>
                                </div>
                                @if ($message->subject)
                                    <p class="mt-0.5 text-sm font-semibold text-gray-800 dark:text-white">
                                        {{ $message->subject }}
                                    </p>
                                @endif
                            </div>
                        </div>

                        {{-- Body --}}
                        <div class="prose prose-sm ml-11 max-w-none text-gray-700 dark:text-gray-300">
                            {!! nl2br(e($message->body)) !!}
                        </div>
                    </div>
                @endforeach

                @if ($threadDrafts->isNotEmpty())
                    <div class="space-y-3 bg-yellow-50/40 p-4 dark:bg-yellow-900/10">
                        @foreach ($threadDrafts as $draft)
                            @include('livewire.partials.email-draft', ['draft' => $draft])
                        @endforeach
                    </div>
                @endif
            </div>
        </details>
    @empty
        <p class="text-sm text-gray-400">{{ __('common.no_records') }}</p>
    @endforelse

    {{-- ─── Drafts pending approval ─────────────────────────────────────────── --}}
    @if ($unthreadedDrafts->isNotEmpty())
        <div class="space-y-3">
            <div class="flex items-center gap-2">
                <span class="text-xs font-semibold uppercase tracking-wider text-gray-400">
                    {{ __('emails.draft_resource_label_plural') }}
                </span>
                <span
                    class="rounded-full bg-yellow-100 px-2 py-0.5 text-xs font-bold text-yellow-700 dark:bg-yellow-900/40 dark:text-yellow-300">
                    {{ $unthreadedDrafts->count() }}
                </span>
            </div>

            @foreach ($unthreadedDrafts as $draft)
                @include('livewire.partials.email-draft', ['draft' => $draft])
            @endforeach
        </div>
    @endif

    @if ($showDraftEditor && $selectedDraftId)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 sm:p-6"
            role="dialog" aria-modal="true" aria-labelledby="draft-editor-modal-title"
            wire:keydown.escape.window="closeDraftEditor"
            x-on:draft-editor-close.window="$wire.closeDraftEditor()">
            <button type="button" wire:click="closeDraftEditor"
                class="absolute inset-0 cursor-default bg-gray-950/60 backdrop-blur-sm"
                aria-label="{{ __('common.cancel') }}"></button>
            <div
                class="relative max-h-[92vh] w-full max-w-5xl overflow-y-auto rounded-2xl border border-gray-200 bg-white p-5 shadow-2xl dark:border-gray-700 dark:bg-gray-900">
                <div class="mb-4 flex items-center justify-between">
                    <h2 id="draft-editor-modal-title"
                        class="text-base font-semibold text-gray-800 dark:text-gray-100">
                        {{ __('emails.draft_action_approve') }}
                    </h2>
                    <button wire:click="closeDraftEditor" aria-label="{{ __('common.cancel') }}"
                        class="rounded-md p-1 text-gray-500 hover:bg-gray-200 dark:hover:bg-gray-700">
                        <svg class="h-5 w-5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"
                            fill="currentColor">
                            <path
                                d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z" />
                        </svg>
                    </button>
                </div>
                <livewire:draft-editor :draft-id="$selectedDraftId" :key="'draft-' . $selectedDraftId" />
            </div>
        </div>
    @endif

    {{-- ─── Generating spinner ──────────────────────────────────────────────── --}}
    @if ($generating)
        <div
            class="flex items-center gap-4 rounded-2xl border border-blue-200 bg-blue-50 p-4 shadow-sm dark:border-blue-700/60 dark:bg-blue-900/20">
            <div
                class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-blue-100 dark:bg-blue-900/40">
                <svg class="h-5 w-5 animate-spin text-blue-500" xmlns="http://www.w3.org/2000/svg" fill="none"
                    viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor"
                        stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                </svg>
            </div>
            <div>
                <p class="text-sm font-semibold text-blue-800 dark:text-blue-200">{{ __('emails.draft_generating') }}
                </p>
                <p class="text-xs text-blue-600 dark:text-blue-400">{{ __('emails.draft_generating_hint') }}</p>
            </div>
        </div>
    @endif

    {{-- ─── AI email generation modal ──────────────────────────────────────── --}}
    @if ($showGenerateEmail)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 sm:p-6"
            role="dialog" aria-modal="true" aria-labelledby="generate-email-modal-title"
            wire:keydown.escape.window="$set('showGenerateEmail', false)">
            <button type="button" wire:click="$set('showGenerateEmail', false)"
                class="absolute inset-0 cursor-default bg-gray-950/60 backdrop-blur-sm"
                aria-label="{{ __('common.cancel') }}"></button>
            <div
                class="relative max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-2xl border border-gray-200 bg-white shadow-2xl dark:border-gray-700 dark:bg-gray-900">
                <div
                    class="flex items-center justify-between border-b border-gray-100 bg-gray-50 px-5 py-4 dark:border-gray-700 dark:bg-gray-800">
                    <h2 id="generate-email-modal-title"
                        class="text-base font-semibold text-gray-800 dark:text-gray-100">
                        {{ __('emails.action_generate') }}
                    </h2>
                    <button wire:click="$set('showGenerateEmail', false)"
                        aria-label="{{ __('common.cancel') }}"
                        class="rounded-md p-1 text-gray-500 hover:bg-gray-200 dark:hover:bg-gray-700">
                        <svg class="h-5 w-5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"
                            fill="currentColor">
                            <path
                                d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z" />
                        </svg>
                    </button>
                </div>
                <div class="grid gap-4 p-5 sm:grid-cols-2">
                    <label class="space-y-1 sm:col-span-2">
                        <span class="text-sm font-medium text-gray-700 dark:text-gray-300">
                            {{ __('emails.campaign_field_optional') }}
                        </span>
                        <select wire:model="selectedCampaignId"
                            class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                            <option value="">{{ __('emails.campaign_field_optional') }}</option>
                            @foreach ($campaigns as $campaign)
                                <option value="{{ $campaign->id }}">{{ $campaign->name }}</option>
                            @endforeach
                        </select>
                        @error('selectedCampaignId')
                            <span class="text-sm text-red-600">{{ $message }}</span>
                        @enderror
                    </label>

                    <label class="space-y-1">
                        <span class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('ai.language') }}</span>
                        <select wire:model="generationLanguage"
                            class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                            @foreach (['English', 'Bulgarian', 'German', 'French', 'Spanish'] as $language)
                                <option value="{{ $language }}">{{ $language }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="space-y-1">
                        <span class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('ai.tone') }}</span>
                        <select wire:model="generationTone"
                            class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                            @foreach (['professional', 'friendly', 'casual', 'formal'] as $tone)
                                <option value="{{ $tone }}">{{ __("ai.tone_{$tone}") }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="space-y-1">
                        <span class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('ai.length') }}</span>
                        <select wire:model="generationLength"
                            class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                            @foreach (['short', 'medium', 'long'] as $length)
                                <option value="{{ $length }}">{{ __("ai.length_{$length}") }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="space-y-1">
                        <span
                            class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('ai.personalisation') }}</span>
                        <select wire:model="generationPersonalisation"
                            class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                            @foreach (['low', 'medium', 'high'] as $personalisation)
                                <option value="{{ $personalisation }}">{{ __("ai.personalisation_{$personalisation}") }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="space-y-1 sm:col-span-2">
                        <span
                            class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('ai.opener_style') }}</span>
                        <select wire:model="generationOpenerStyle"
                            class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                            @foreach (['question', 'compliment', 'observation', 'direct'] as $opener)
                                <option value="{{ $opener }}">{{ __("ai.opener_{$opener}") }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                        <input type="checkbox" wire:model="generationIncludeCta"
                            class="rounded border-gray-300 text-primary-600 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-800">
                        {{ __('ai.include_cta') }}
                    </label>
                    <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                        <input type="checkbox" wire:model="generationIncludePs"
                            class="rounded border-gray-300 text-primary-600 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-800">
                        {{ __('ai.include_ps') }}
                    </label>
                </div>
                <div
                    class="flex justify-end gap-3 border-t border-gray-100 px-5 py-4 dark:border-gray-700">
                    <button wire:click="$set('showGenerateEmail', false)"
                        class="rounded-lg border border-gray-300 px-4 py-2 text-sm text-gray-600 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-300 dark:hover:bg-gray-700">
                        {{ __('common.cancel') }}
                    </button>
                    <button wire:click="generateAiDraft" wire:loading.attr="disabled"
                        class="rounded-lg bg-brand-orange px-4 py-2 text-sm font-semibold text-white shadow-sm hover:opacity-90 disabled:opacity-50">
                        <span wire:loading.remove wire:target="generateAiDraft">{{ __('emails.action_generate') }}</span>
                        <span wire:loading wire:target="generateAiDraft">{{ __('common.generating') }}…</span>
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- ─── Manual reply compose ────────────────────────────────────────────── --}}
    @if ($showManualReply)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 sm:p-6"
            role="dialog" aria-modal="true" aria-labelledby="send-email-modal-title"
            wire:keydown.escape.window="$set('showManualReply', false)">
            <button type="button" wire:click="$set('showManualReply', false)"
                class="absolute inset-0 cursor-default bg-gray-950/60 backdrop-blur-sm"
                aria-label="{{ __('common.cancel') }}"></button>
            <div
                class="relative w-full max-w-2xl overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-2xl dark:border-gray-700 dark:bg-gray-900">
            <div
                class="flex items-center justify-between border-b border-gray-100 bg-gray-50 px-5 py-3 dark:border-gray-700 dark:bg-gray-800">
                <span id="send-email-modal-title"
                    class="flex items-center gap-2 text-sm font-semibold text-gray-700 dark:text-gray-200">
                    <svg class="h-4 w-4 text-gray-500" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"
                        fill="currentColor">
                        <path
                            d="M3 4a2 2 0 0 0-2 2v1.161l8.441 4.221a1.25 1.25 0 0 0 1.118 0L19 7.162V6a2 2 0 0 0-2-2H3Z" />
                        <path
                            d="m19 8.839-7.77 3.885a2.75 2.75 0 0 1-2.46 0L1 8.839V14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V8.839Z" />
                    </svg>
                    {{ __('emails.action_send') }}
                </span>
                <button wire:click="$set('showManualReply', false)"
                    aria-label="{{ __('common.cancel') }}"
                    class="rounded-md p-1 text-gray-500 hover:bg-gray-200 dark:hover:bg-gray-700">
                    <svg class="h-5 w-5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"
                        fill="currentColor">
                        <path
                            d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z" />
                    </svg>
                </button>
            </div>
            <div class="space-y-3 p-5">
                <label class="block space-y-1">
                    <span class="text-sm font-medium text-gray-700 dark:text-gray-300">
                        {{ __('emails.campaign_field_optional') }}
                    </span>
                    <select wire:model="selectedCampaignId"
                        class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                        <option value="">{{ __('emails.campaign_field_optional') }}</option>
                        @foreach ($campaigns as $campaign)
                            <option value="{{ $campaign->id }}">{{ $campaign->name }}</option>
                        @endforeach
                    </select>
                </label>
                <input type="text" wire:model="manualReplySubject"
                    x-init="$nextTick(() => $el.focus())"
                    placeholder="{{ __('emails.draft_field_subject') }}"
                    class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-800 dark:text-white dark:placeholder-gray-500" />
                @error('manualReplySubject')
                    <p class="text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                @enderror
                <textarea wire:model="manualReplyBody" rows="6"
                    class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-800 dark:text-white dark:placeholder-gray-500"></textarea>
                @error('manualReplyBody')
                    <p class="text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                @enderror
                <div class="mt-4 flex justify-end gap-3">
                    <button wire:click="$set('showManualReply', false)"
                        class="rounded-lg border border-gray-300 px-4 py-2 text-sm text-gray-600 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-300 dark:hover:bg-gray-700">
                        {{ __('common.cancel') }}
                    </button>
                    <button wire:click="saveManualReply"
                        class="rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-primary-500 focus:ring-offset-1">
                        {{ __('common.send') }}
                    </button>
                </div>
            </div>
            </div>
        </div>
    @endif

    @else
        <div
            class="flex min-h-56 flex-col items-center justify-center gap-4 rounded-2xl border border-dashed border-gray-300 bg-gray-50 px-6 py-10 text-center dark:border-gray-700 dark:bg-gray-800/40">
            <div
                class="flex h-12 w-12 items-center justify-center rounded-full bg-primary-100 text-primary-600 dark:bg-primary-900/40 dark:text-primary-400">
                <svg class="h-6 w-6" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor">
                    <path d="M3 4a2 2 0 0 0-2 2v1.161l8.441 4.221a1.25 1.25 0 0 0 1.118 0L19 7.162V6a2 2 0 0 0-2-2H3Z" />
                    <path
                        d="m19 8.839-7.77 3.885a2.75 2.75 0 0 1-2.46 0L1 8.839V14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V8.839Z" />
                </svg>
            </div>
            <div class="space-y-1">
                <h3 class="text-base font-semibold text-gray-800 dark:text-gray-100">
                    {{ __('emails.email_not_configured') }}
                </h3>
                <p class="text-sm text-gray-500 dark:text-gray-400">
                    {{ __('emails.configure_email_body') }}
                </p>
            </div>
            <a href="{{ $emailConfigurationUrl }}"
                class="inline-flex items-center rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-primary-700">
                {{ __('emails.configure_email') }}
            </a>
        </div>
    @endif
</div>
