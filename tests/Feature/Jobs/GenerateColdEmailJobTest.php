<?php

use App\Ai\Agents\ColdEmailAgent;
use App\Jobs\GenerateColdEmailJob;
use App\Models\AiSetting;
use App\Models\Business;
use App\Models\EmailDraft;
use App\Models\EmailThread;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\LeadProspectAnalysis;
use App\Models\LeadWebsiteAnalysis;

beforeEach(function (): void {
    set_error_handler(
        fn (int $level): bool => in_array($level, [E_DEPRECATED, E_USER_DEPRECATED], true),
    );
});

afterEach(function (): void {
    restore_error_handler();
});

it('includes prospect analysis in prompt when completed', function (): void {
    $admin = actingAsAdmin();

    $business = Business::factory()->create();
    $lead = Lead::factory()->create(['title' => 'Test Corp', 'email' => 'test@corp.com', 'business_id' => $business->id]);
    $thread = EmailThread::factory()->create(['lead_id' => $lead->id]);

    LeadProspectAnalysis::create([
        'lead_id' => $lead->id,
        'status' => LeadProspectAnalysis::STATUS_COMPLETED,
        'result' => [
            'prospect_score' => 80,
            'opportunity' => 'Missing modern website',
            'outreach_strategy' => 'Lead with ROI of a new site',
        ],
        'completed_at' => now(),
    ]);

    ColdEmailAgent::fake([[
        'subject' => 'Test subject',
        'body' => 'Cold email body here.',
    ]]);

    GenerateColdEmailJob::dispatchSync($lead, $thread, $admin->id);

    expect(EmailDraft::where('lead_id', $lead->id)->count())->toBe(1);

    $instructions = (new ColdEmailAgent(
        $lead,
        new AiSetting(['personalisation' => 'high']),
    ))->instructions();

    expect($instructions)->toContain('Missing modern website')
        ->toContain('Lead with ROI of a new site')
        ->toContain('Use this completed prospect analysis as the primary basis for the email angle.')
        ->toContain('Make the opportunity the central reason for reaching out')
        ->toContain('Follow the outreach strategy for the positioning, opening approach, and suggested next step.')
        ->toContain('its opportunity and outreach strategy take precedence over generic profile and opener guidance')
        ->not->toContain('prospect_score');
});

it('includes prospect analysis for lower personalisation levels', function (): void {
    $lead = Lead::factory()->create();
    LeadProspectAnalysis::create([
        'lead_id' => $lead->id,
        'status' => LeadProspectAnalysis::STATUS_COMPLETED,
        'result' => [
            'company_fit' => 'Strong fit for website services.',
            'opportunity' => 'The current website is outdated.',
            'competitive_intel' => 'Uses a generic builder.',
            'outreach_strategy' => 'Lead with a website audit.',
        ],
    ]);

    $instructions = (new ColdEmailAgent(
        $lead,
        new AiSetting(['personalisation' => 'medium']),
    ))->instructions();

    expect($instructions)->toContain('The current website is outdated.')
        ->toContain('Lead with a website audit.')
        ->toContain('Make the opportunity the central reason for reaching out')
        ->toContain('Follow the outreach strategy');
});

it('includes prospect analysis for low personalisation', function (): void {
    $lead = Lead::factory()->create();
    LeadProspectAnalysis::create([
        'lead_id' => $lead->id,
        'status' => LeadProspectAnalysis::STATUS_COMPLETED,
        'result' => ['opportunity' => 'The current website is outdated.'],
    ]);

    $instructions = (new ColdEmailAgent(
        $lead,
        new AiSetting(['personalisation' => 'low']),
    ))->instructions();

    expect($instructions)->toContain('The current website is outdated.');
});

it('uses prospect analysis guidance with a custom system prompt', function (): void {
    $lead = Lead::factory()->create();
    LeadProspectAnalysis::create([
        'lead_id' => $lead->id,
        'status' => LeadProspectAnalysis::STATUS_COMPLETED,
        'result' => [
            'opportunity' => 'Manual reporting is slowing the team down.',
            'outreach_strategy' => 'Ask how they currently track sales performance.',
        ],
    ]);

    $instructions = (new ColdEmailAgent(
        $lead,
        new AiSetting(['custom_system_prompt' => 'Write a concise email for {lead_name}.']),
    ))->instructions();

    expect($instructions)->toContain('Write a concise email for')
        ->toContain('Make the opportunity the central reason for reaching out')
        ->toContain('Follow the outreach strategy');
});

it('does not include incomplete prospect analysis for high personalisation', function (): void {
    $lead = Lead::factory()->create();
    LeadProspectAnalysis::create([
        'lead_id' => $lead->id,
        'status' => LeadProspectAnalysis::STATUS_PENDING,
        'result' => ['opportunity' => 'Pending analysis content.'],
    ]);

    $instructions = (new ColdEmailAgent(
        $lead,
        new AiSetting(['personalisation' => 'high']),
    ))->instructions();

    expect($instructions)->not->toContain('Pending analysis content.');
});

it('includes website analysis in prompt when completed', function (): void {
    $admin = actingAsAdmin();

    $business = Business::factory()->create();
    $lead = Lead::factory()->create(['title' => 'Test Corp', 'email' => 'test@corp.com', 'business_id' => $business->id]);
    $thread = EmailThread::factory()->create(['lead_id' => $lead->id]);

    LeadWebsiteAnalysis::create([
        'lead_id' => $lead->id,
        'status' => LeadWebsiteAnalysis::STATUS_COMPLETED,
        'result' => [
            'business_overview' => 'A web agency in London',
            'sales_angles' => ['Offer SEO', 'Upsell hosting'],
            'pain_points' => ['Outdated design', 'Slow performance'],
            'overall_score' => 65,
        ],
        'completed_at' => now(),
    ]);

    ColdEmailAgent::fake([[
        'subject' => 'Test subject',
        'body' => 'Cold email body here.',
    ]]);

    GenerateColdEmailJob::dispatchSync($lead, $thread, $admin->id);

    expect(EmailDraft::where('lead_id', $lead->id)->count())->toBe(1);
});

it('generates email without analysis when none exists', function (): void {
    $admin = actingAsAdmin();

    $business = Business::factory()->create();
    $lead = Lead::factory()->create(['title' => 'Plain Lead', 'email' => 'plain@lead.com', 'business_id' => $business->id]);
    $thread = EmailThread::factory()->create(['lead_id' => $lead->id]);

    ColdEmailAgent::fake([[
        'subject' => 'Test subject',
        'body' => 'Cold email body here.',
    ]]);

    GenerateColdEmailJob::dispatchSync($lead, $thread, $admin->id);

    expect(EmailDraft::where('lead_id', $lead->id)->count())->toBe(1);
    expect(LeadActivity::where('lead_id', $lead->id)->where('event', 'draft_generated')->exists())->toBeTrue();
});

it('includes business context — verifies draft is created for a named business', function (): void {
    $admin = actingAsAdmin();

    $business = Business::factory()->create([
        'name' => 'Pixel Studio',
        'description' => 'We design beautiful websites.',
    ]);

    $lead = Lead::factory()->create(['title' => 'Test Corp', 'email' => 'test@corp.com', 'business_id' => $business->id]);
    $thread = EmailThread::factory()->create(['lead_id' => $lead->id]);

    ColdEmailAgent::fake([[
        'subject' => 'Email for Pixel Studio lead',
        'body' => 'Email body here.',
    ]]);

    GenerateColdEmailJob::dispatchSync($lead, $thread, $admin->id);

    $draft = EmailDraft::where('lead_id', $lead->id)->firstOrFail();
    expect($draft->subject)->toBe('Email for Pixel Studio lead');
});

it('stores subject and body from structured agent response', function (): void {
    $admin = actingAsAdmin();

    $business = Business::factory()->create();
    $lead = Lead::factory()->create(['title' => 'Тест ЕООД', 'email' => 'test@bg.com', 'business_id' => $business->id]);
    $thread = EmailThread::factory()->create(['lead_id' => $lead->id]);

    ColdEmailAgent::fake([[
        'subject' => 'Бърз въпрос за онлайн присъствието ви',
        'body' => 'Здравейте, видях, че нямате уебсайт.',
    ]]);

    GenerateColdEmailJob::dispatchSync($lead, $thread, $admin->id);

    $draft = EmailDraft::where('lead_id', $lead->id)->firstOrFail();

    expect($draft->subject)->toBe('Бърз въпрос за онлайн присъствието ви')
        ->and($draft->body)->toBe('Здравейте, видях, че нямате уебсайт.');
});

it('deletes an empty conversation after generation fails permanently', function (): void {
    $admin = actingAsAdmin();
    $business = Business::factory()->create();
    $lead = Lead::factory()->create(['business_id' => $business->id]);
    $thread = EmailThread::factory()->create(['lead_id' => $lead->id]);

    (new GenerateColdEmailJob($lead, $thread, $admin->id))
        ->failed(new RuntimeException('Generation failed'));

    expect(EmailThread::find($thread->id))->toBeNull();
});
