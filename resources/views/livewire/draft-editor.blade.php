<div x-data="{ tab: 'editor' }" @draft-refined.window="tab = 'editor'" class="flex flex-col gap-4"
    @if ($awaitingRefine) wire:poll.3s="pollForRefine" @endif
>

    {{-- Status flash --}}
    @if ($statusMessage)
        <div @class([
            'rounded-lg px-4 py-2 text-sm font-medium',
            'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-300' =>
                $statusType === 'success',
            'bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-300' =>
                $statusType === 'error',
        ])>
            {{ $statusMessage }}
        </div>
    @endif

    {{-- AI refinement in-progress indicator --}}
    @if ($awaitingRefine)
        <div class="flex items-center gap-2 rounded-lg bg-amber-50 dark:bg-amber-900/20 px-4 py-2 text-sm text-amber-800 dark:text-amber-300">
            <svg class="h-4 w-4 animate-spin" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
            </svg>
            AI is working on your refinement…
        </div>
    @endif

    {{-- Header bar --}}
    <div class="flex items-end justify-between gap-4 border-b border-gray-200 dark:border-gray-700">
        <div class="-mb-px flex gap-1 overflow-x-auto">
            <button x-on:click="tab = 'editor'"
                :class="tab === 'editor' ? 'border-brand-blue text-brand-blue dark:text-primary-400' :
                    'border-transparent text-gray-500 hover:border-gray-300 hover:text-gray-700 dark:text-gray-400 dark:hover:border-gray-600 dark:hover:text-gray-200'"
                class="inline-flex items-center gap-2 whitespace-nowrap border-b-2 px-4 py-3 text-sm font-medium transition">
                <svg class="h-3.5 w-3.5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"
                    fill="currentColor" aria-hidden="true">
                    <path
                        d="M13.586 3.586a2 2 0 1 1 2.828 2.828l-8.5 8.5a1 1 0 0 1-.39.242l-3 1a1 1 0 0 1-1.266-1.266l1-3a1 1 0 0 1 .242-.39l8.5-8.5Zm-7.9 8.9-.75 2.25 2.25-.75 7.4-7.4a.5.5 0 0 0-.707-.707l-8.193 6.607Z" />
                </svg>
                Editor
            </button>
            <button x-on:click="tab = 'preview'"
                :class="tab === 'preview' ? 'border-brand-blue text-brand-blue dark:text-primary-400' :
                    'border-transparent text-gray-500 hover:border-gray-300 hover:text-gray-700 dark:text-gray-400 dark:hover:border-gray-600 dark:hover:text-gray-200'"
                class="inline-flex items-center gap-2 whitespace-nowrap border-b-2 px-4 py-3 text-sm font-medium transition">
                <svg class="h-3.5 w-3.5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"
                    fill="currentColor" aria-hidden="true">
                    <path d="M10 12.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5Z" />
                    <path fill-rule="evenodd"
                        d="M.664 10.59a1.651 1.651 0 0 1 0-1.186A10.004 10.004 0 0 1 10 3c4.257 0 7.893 2.66 9.336 6.41.147.381.146.804 0 1.186A10.004 10.004 0 0 1 10 17c-4.257 0-7.893-2.66-9.336-6.41ZM14 10a4 4 0 1 1-8 0 4 4 0 0 1 8 0Z"
                        clip-rule="evenodd" />
                </svg>
                Preview
            </button>
            <button x-on:click="tab = 'refine'"
                :class="tab === 'refine' ? 'border-brand-blue text-brand-blue dark:text-primary-400' :
                    'border-transparent text-gray-500 hover:border-gray-300 hover:text-gray-700 dark:text-gray-400 dark:hover:border-gray-600 dark:hover:text-gray-200'"
                class="inline-flex items-center gap-2 whitespace-nowrap border-b-2 px-4 py-3 text-sm font-medium transition">
                <svg class="h-3.5 w-3.5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"
                    fill="currentColor" aria-hidden="true">
                    <path
                        d="M15.98 1.804a1 1 0 0 0-1.96 0l-.24 1.192a1 1 0 0 1-.784.785l-1.192.238a1 1 0 0 0 0 1.962l1.192.238a1 1 0 0 1 .785.785l.238 1.192a1 1 0 0 0 1.962 0l.238-1.192a1 1 0 0 1 .785-.785l1.192-.238a1 1 0 0 0 0-1.962l-1.192-.238a1 1 0 0 1-.785-.785l-.238-1.192ZM6.95 5.68a1 1 0 0 0-1.9 0l-.68 2.05a1 1 0 0 1-.63.64l-2.05.68a1 1 0 0 0 0 1.9l2.05.68a1 1 0 0 1 .63.63l.68 2.05a1 1 0 0 0 1.9 0l.68-2.05a1 1 0 0 1 .63-.63l2.05-.68a1 1 0 0 0 0-1.9l-2.05-.68a1 1 0 0 1-.63-.64L6.95 5.68Z" />
                </svg>
                AI Refine
            </button>
            <button x-on:click="tab = 'history'"
                :class="tab === 'history' ? 'border-brand-blue text-brand-blue dark:text-primary-400' :
                    'border-transparent text-gray-500 hover:border-gray-300 hover:text-gray-700 dark:text-gray-400 dark:hover:border-gray-600 dark:hover:text-gray-200'"
                class="inline-flex items-center gap-2 whitespace-nowrap border-b-2 px-4 py-3 text-sm font-medium transition">
                <svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"
                    fill="currentColor" aria-hidden="true">
                    <path fill-rule="evenodd"
                        d="M10 3a7 7 0 1 1-6.326 4h1.609A5.5 5.5 0 1 0 6.5 5.37L4.604 7.264A.75.75 0 0 1 3.5 6.16L6.47 3.22A.75.75 0 0 1 7.5 4.28L5.87 5.9A6.95 6.95 0 0 1 10 3Zm.75 3.25a.75.75 0 0 0-1.5 0v4a.75.75 0 0 0 .22.53l2.5 2.5a.75.75 0 1 0 1.06-1.06l-2.28-2.28V6.25Z"
                        clip-rule="evenodd" />
                </svg>
                History ({{ count($versions) }})
            </button>
        </div>

        <div class="pb-2">
            <button wire:click="send" wire:loading.attr="disabled" @disabled($draft?->status === 'sent' || $sending)
                class="rounded-md bg-brand-teal text-white px-3 py-1.5 text-xs font-medium hover:opacity-90 disabled:opacity-50 transition">
                {{ $draft?->status === 'sent' ? 'Sent' : 'Send Email' }}
            </button>
        </div>
    </div>

    {{-- Editor tab --}}
    <div x-show="tab === 'editor'">
        <div class="flex flex-col gap-3">
            <div>
                <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-400">
                    {{ __('emails.recipient_email') }}
                </label>
                <input wire:model.live="recipientEmail" type="email"
                    class="w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-brand-blue dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100"
                    placeholder="recipient@example.com">
                @error('recipientEmail')
                    <p class="mt-1 text-xs text-red-600 dark:text-red-400">{{ $message }}</p>
                @enderror
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 dark:text-gray-400 mb-1">Subject</label>
                <input wire:model.live="subject" type="text"
                    class="w-full rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 px-3 py-2 text-sm text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-brand-blue"
                    placeholder="Email subject…">
            </div>
            <div class="flex-1">
                <label class="block text-xs font-medium text-gray-600 dark:text-gray-400 mb-1">Body</label>
                <textarea wire:model.live="body" rows="18"
                    class="w-full rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 px-3 py-2 text-sm text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-brand-blue font-mono resize-y"
                    placeholder="Email body…"></textarea>
            </div>
            <button wire:click="save"
                class="self-end rounded-md bg-brand-blue text-white px-4 py-2 text-sm font-medium hover:opacity-90 transition">
                Save Draft
            </button>
        </div>
    </div>

    {{-- Preview tab --}}
    <div x-show="tab === 'preview'">
        <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-900">
            <div class="border-b border-gray-100 px-6 py-5 dark:border-gray-700">
                <h3 class="text-xl font-normal text-gray-900 dark:text-gray-100">
                    {{ $subject ?: __('emails.draft_field_subject') }}
                </h3>
                <div class="mt-5 flex items-start gap-3">
                    <div
                        class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-primary-100 text-sm font-semibold uppercase text-primary-700 dark:bg-primary-900/50 dark:text-primary-300">
                        {{ Str::substr($senderName, 0, 1) ?: 'S' }}
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-baseline gap-1 text-sm">
                            <span class="font-semibold text-gray-900 dark:text-gray-100">{{ $senderName }}</span>
                            <span class="truncate text-xs text-gray-500 dark:text-gray-400">
                                &lt;{{ $senderEmail }}&gt;
                            </span>
                        </div>
                        <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                            to {{ $recipientEmail ?: 'recipient' }}
                        </p>
                    </div>
                </div>
            </div>
            <div class="px-6 py-5">
                <div
                    class="m-0 whitespace-pre-wrap p-0 text-sm leading-6 text-gray-800 dark:text-gray-200">{{ ltrim($body) }}</div>
            </div>
        </div>
    </div>

    {{-- AI Refine tab --}}
    <div x-show="tab === 'refine'" class="flex flex-col gap-4">
        <p class="text-sm text-gray-600 dark:text-gray-400">
            Describe the change you want the AI to make to this draft. For example: <em>"Make it shorter"</em>, <em>"Add
                a P.S. line"</em>, <em>"Change tone to casual"</em>.
        </p>
        <textarea wire:model="refineInput" rows="4"
            class="w-full rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 px-3 py-2 text-sm text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-brand-blue resize-y"
            placeholder="e.g. Make it shorter and punchier…"></textarea>
        <button wire:click="refine" wire:loading.attr="disabled" @disabled($refining)
            class="self-start rounded-md bg-brand-orange text-white px-4 py-2 text-sm font-medium hover:opacity-90 disabled:opacity-50 transition">
            <span wire:loading.remove wire:target="refine">Refine with AI</span>
            <span wire:loading wire:target="refine">Refining…</span>
        </button>
        <p class="text-xs text-gray-500 dark:text-gray-400">
            The AI will re-generate the body. Results appear automatically in the Editor tab once complete (usually under 30 s). A snapshot of the current version is saved to History before overwriting.
        </p>
    </div>

    {{-- History tab --}}
    <div x-show="tab === 'history'">
        <div class="rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 p-4">
            <p class="text-sm font-semibold text-gray-800 dark:text-gray-200 mb-3">Version History</p>
            @forelse ($versions as $v)
                <div
                    class="flex items-center justify-between py-1.5 border-b border-gray-100 dark:border-gray-800 last:border-0">
                    <span class="text-xs text-gray-600 dark:text-gray-400">
                        v{{ $v['version'] }} — {{ $v['created_at'] }}
                    </span>
                    <button wire:click="restoreVersion({{ $v['version'] }})"
                        class="text-xs text-brand-blue hover:underline">
                        Restore
                    </button>
                </div>
            @empty
                <p class="text-xs text-gray-400">No previous versions.</p>
            @endforelse
        </div>
    </div>
</div>
