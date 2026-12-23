<?php

namespace App\Providers;

use App\Events\LeadRepliedEvent;
use App\Listeners\HandleLeadReplied;
use App\Models\EmailDraft;
use App\Models\Lead;
use App\Models\Playbook;
use App\Observers\LeadObserver;
use App\Policies\EmailDraftPolicy;
use App\Policies\LeadPolicy;
use App\Policies\PlaybookPolicy;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        Lead::observe(LeadObserver::class);

        Gate::policy(Lead::class, LeadPolicy::class);
        Gate::policy(EmailDraft::class, EmailDraftPolicy::class);
        Gate::policy(Playbook::class, PlaybookPolicy::class);

        Event::listen(LeadRepliedEvent::class, HandleLeadReplied::class);
    }
}
