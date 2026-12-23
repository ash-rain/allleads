<div class="relative space-y-0">
    @forelse ($activities as $activity)
        <div class="relative flex gap-4 pb-6 last:pb-0">
            @if (! $loop->last)
                <div class="absolute bottom-0 left-[7px] top-4 w-px bg-gray-200 dark:bg-gray-700"></div>
            @endif
            <div
                class="relative z-10 mt-1.5 h-3.5 w-3.5 shrink-0 rounded-full border-2 border-white bg-primary-500 ring-2 ring-primary-100 dark:border-gray-900 dark:ring-primary-900/50"></div>
            <div class="min-w-0 flex-1 rounded-xl border border-gray-200 bg-white px-4 py-3 shadow-sm dark:border-gray-700 dark:bg-gray-800/60">
                <p class="text-sm text-gray-700 dark:text-gray-200">
                    @php
                        $msg = match ($activity->event) {
                            'created' => __('leads.activity_created'),
                            'status_changed' => __('leads.activity_status_changed', [
                                'from' => $activity->payload['from'] ?? '',
                                'to' => $activity->payload['to'] ?? '',
                            ]),
                            'tag_added' => __('leads.activity_tag_added', ['tag' => $activity->payload['tag'] ?? '']),
                            'tag_removed' => __('leads.activity_tag_removed', [
                                'tag' => $activity->payload['tag'] ?? '',
                            ]),
                            'assignee_changed' => __('leads.activity_assignee_changed'),
                            'email_sent' => __('leads.activity_email_sent'),
                            'reply_received' => __('leads.activity_reply_received'),
                            'note_added' => __('leads.activity_note_added'),
                            default => $activity->event,
                        };
                    @endphp
                    {{ $msg }}
                </p>
                <p class="mt-0.5 text-xs text-gray-400">
                    {{ $activity->actor?->name ?? __('leads.activity_system') }}
                    <span aria-hidden="true">·</span>
                    {{ $activity->created_at?->diffForHumans() }}
                </p>
            </div>
        </div>
    @empty
        <p class="text-sm text-gray-400">{{ __('common.no_records') }}</p>
    @endforelse
</div>
