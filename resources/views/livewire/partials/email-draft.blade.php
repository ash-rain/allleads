<div @class([
        'overflow-hidden rounded-xl border bg-white shadow-sm dark:bg-gray-900',
        'border-green-300 dark:border-green-700/60' => $draft->status === 'sent',
        'border-red-300 dark:border-red-700/60' => $draft->status === 'failed',
        'border-yellow-300 dark:border-yellow-700/60' => ! in_array($draft->status, ['sent', 'failed'], true),
    ])
        wire:key="draft-preview-{{ $draft->id }}">
        <div @class([
            'border-l-4 px-5 py-4',
            'border-green-500' => $draft->status === 'sent',
            'border-red-500' => $draft->status === 'failed',
            'border-yellow-400' => ! in_array($draft->status, ['sent', 'failed'], true),
        ])>
            <div class="mb-2 flex items-start justify-between gap-2">
                <div class="flex items-center gap-2">
                    @if ($draft->status === 'sent')
                        <svg class="h-4 w-4 shrink-0 text-green-600 dark:text-green-400"
                            xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor">
                            <path fill-rule="evenodd"
                                d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm3.78-9.72a.75.75 0 0 0-1.06-1.06L9 10.94 7.28 9.22a.75.75 0 1 0-1.06 1.06l2.25 2.25a.75.75 0 0 0 1.06 0l4.25-4.25Z"
                                clip-rule="evenodd" />
                        </svg>
                    @else
                        <svg @class([
                            'h-4 w-4 shrink-0',
                            'text-red-500' => $draft->status === 'failed',
                            'text-yellow-500' => $draft->status !== 'failed',
                        ]) xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor">
                            <path
                                d="M2.695 14.763l-1.262 3.154a.5.5 0 0 0 .65.65l3.155-1.262a4 4 0 0 0 1.343-.885L17.5 5.5a2.121 2.121 0 0 0-3-3L3.58 13.42a4 4 0 0 0-.885 1.343Z" />
                        </svg>
                    @endif
                    <span class="text-sm font-semibold text-gray-800 dark:text-gray-100">
                        {{ __('emails.draft_status_' . $draft->status) }}
                    </span>
                    <span
                        class="rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-500 dark:bg-gray-700 dark:text-gray-400">
                        v{{ $draft->version }}
                    </span>
                </div>
                <span class="text-xs text-gray-400">{{ $draft->created_at->diffForHumans() }}</span>
            </div>

            @if ($draft->status === 'failed' && $draft->error)
                <p class="mt-3 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700 dark:bg-red-900/20 dark:text-red-300">
                    {{ $draft->error }}
                </p>
            @endif

            <div class="mt-4 flex items-center gap-2">
                <button wire:click="openDraftEditor({{ $draft->id }})"
                    class="inline-flex items-center gap-1.5 rounded-lg bg-primary-600 px-3 py-1.5 text-xs font-semibold text-white shadow-sm hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-primary-500 focus:ring-offset-1">
                    <svg class="h-3.5 w-3.5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"
                        fill="currentColor">
                        <path d="M10 12.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5Z" />
                        <path fill-rule="evenodd"
                            d="M.664 10.59a1.651 1.651 0 0 1 0-1.186A10.004 10.004 0 0 1 10 3c4.257 0 7.893 2.66 9.336 6.41.147.381.146.804 0 1.186A10.004 10.004 0 0 1 10 17c-4.257 0-7.893-2.66-9.336-6.41ZM14 10a4 4 0 1 1-8 0 4 4 0 0 1 8 0Z"
                            clip-rule="evenodd" />
                    </svg>
                    <span class="max-w-72 truncate">{{ $draft->subject }}</span>
                </button>
                <button wire:click="deleteDraft({{ $draft->id }})"
                    wire:confirm="{{ __('emails.draft_delete_confirm') }}" wire:loading.attr="disabled"
                    wire:target="deleteDraft({{ $draft->id }})"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-red-200 bg-red-50 px-3 py-1.5 text-xs font-semibold text-red-600 hover:bg-red-100 focus:outline-none focus:ring-2 focus:ring-red-500 focus:ring-offset-1 dark:border-red-800 dark:bg-red-900/20 dark:text-red-400 dark:hover:bg-red-900/40">
                    <svg class="h-3.5 w-3.5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"
                        fill="currentColor">
                        <path fill-rule="evenodd"
                            d="M8.75 1A2.75 2.75 0 0 0 6 3.75v.443c-.795.077-1.584.176-2.365.298a.75.75 0 1 0 .23 1.482l.149-.022.841 10.518A2.75 2.75 0 0 0 7.596 19h4.807a2.75 2.75 0 0 0 2.742-2.53l.841-10.52.149.023a.75.75 0 0 0 .23-1.482A41.03 41.03 0 0 0 14 4.193V3.75A2.75 2.75 0 0 0 11.25 1h-2.5ZM10 4c.84 0 1.673.025 2.5.075V3.75c0-.69-.56-1.25-1.25-1.25h-2.5c-.69 0-1.25.56-1.25 1.25v.325C8.327 4.025 9.16 4 10 4ZM8.58 7.72a.75.75 0 0 0-1.5.06l.3 7.5a.75.75 0 1 0 1.5-.06l-.3-7.5Zm4.34.06a.75.75 0 1 0-1.5-.06l-.3 7.5a.75.75 0 1 0 1.5.06l.3-7.5Z"
                            clip-rule="evenodd" />
                    </svg>
                    {{ __('emails.draft_action_delete') }}
                </button>
            </div>
        </div>
    </div>
