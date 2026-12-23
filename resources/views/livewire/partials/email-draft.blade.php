@if ($showDraftEditor && $selectedDraftId === $draft->id)
    <div class="overflow-hidden rounded-xl border border-primary-300 bg-white shadow-md ring-2 ring-primary-100 dark:border-primary-700 dark:bg-gray-900 dark:ring-primary-900/50"
        wire:key="draft-editor-{{ $draft->id }}">
        <div
            class="flex items-center justify-between border-b border-primary-100 bg-primary-50 px-5 py-3 dark:border-primary-800/60 dark:bg-primary-900/20">
            <div class="flex min-w-0 items-center gap-3">
                <div
                    class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-primary-100 dark:bg-primary-900/60">
                    <svg class="h-4 w-4 text-primary-600 dark:text-primary-400" xmlns="http://www.w3.org/2000/svg"
                        viewBox="0 0 20 20" fill="currentColor">
                        <path
                            d="M2.695 14.763l-1.262 3.154a.5.5 0 0 0 .65.65l3.155-1.262a4 4 0 0 0 1.343-.885L17.5 5.5a2.121 2.121 0 0 0-3-3L3.58 13.42a4 4 0 0 0-.885 1.343Z" />
                    </svg>
                </div>
                <div class="min-w-0">
                    <p class="truncate text-sm font-semibold text-gray-800 dark:text-gray-100">
                        {{ $draft->subject }}
                    </p>
                    <p class="text-xs text-primary-600 dark:text-primary-400">
                        {{ __('emails.draft_reviewing') }} · v{{ $draft->version }} ·
                        {{ $draft->created_at->diffForHumans() }}
                    </p>
                </div>
            </div>
            <button wire:click="closeDraftEditor"
                class="ml-4 shrink-0 rounded-lg border border-gray-200 bg-white px-3 py-1.5 text-xs font-medium text-gray-600 hover:bg-gray-100 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700">
                {{ __('common.cancel') }}
            </button>
        </div>
        <div class="p-4">
            <livewire:draft-editor :draft-id="$selectedDraftId" :key="'draft-' . $selectedDraftId" />
        </div>
    </div>
@else
    <div class="overflow-hidden rounded-xl border border-yellow-300 bg-white shadow-sm dark:border-yellow-700/60 dark:bg-gray-900"
        wire:key="draft-preview-{{ $draft->id }}">
        <div class="border-l-4 border-yellow-400 px-5 py-4">
            <div class="mb-2 flex items-start justify-between gap-2">
                <div class="flex items-center gap-2">
                    <svg class="h-4 w-4 shrink-0 text-yellow-500" xmlns="http://www.w3.org/2000/svg"
                        viewBox="0 0 20 20" fill="currentColor">
                        <path
                            d="M2.695 14.763l-1.262 3.154a.5.5 0 0 0 .65.65l3.155-1.262a4 4 0 0 0 1.343-.885L17.5 5.5a2.121 2.121 0 0 0-3-3L3.58 13.42a4 4 0 0 0-.885 1.343Z" />
                    </svg>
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

            <p class="mb-1 text-sm font-semibold text-gray-800 dark:text-white">{{ $draft->subject }}</p>
            <p class="text-sm text-gray-500 line-clamp-3 dark:text-gray-400">
                {{ strip_tags($draft->body) }}
            </p>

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
                    {{ __('emails.draft_action_approve') }}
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
@endif
