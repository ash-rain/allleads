<?php

use App\Filament\Resources\EmailCampaignResource\Pages\CreateEmailCampaign;
use App\Filament\Resources\EmailCampaignResource\Pages\ListEmailCampaigns;
use App\Jobs\GenerateColdEmailJob;
use App\Livewire\ConversationView;
use App\Models\Business;
use App\Models\EmailCampaign;
use App\Models\EmailThread;
use App\Models\Lead;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

beforeEach(function (): void {
    config()->set('services.brevo.login_email', 'platform@example.com');
    config()->set('services.brevo.smtp_key', 'platform-test-key');

    set_error_handler(
        fn (int $level): bool => in_array($level, [E_DEPRECATED, E_USER_DEPRECATED], true),
    );
});

afterEach(function (): void {
    restore_error_handler();
});

it('only lists campaigns for the current business', function (): void {
    $admin = actingAsAdmin();
    $business = Business::factory()->create();
    $otherBusiness = Business::factory()->create();
    $business->users()->attach($admin, ['role' => 'owner']);
    Filament::setTenant($business);

    $campaign = EmailCampaign::create([
        'business_id' => $business->id,
        'name' => 'Current business campaign',
        'status' => 'running',
        'created_by' => $admin->id,
    ]);
    $otherCampaign = EmailCampaign::create([
        'business_id' => $otherBusiness->id,
        'name' => 'Other business campaign',
        'status' => 'running',
        'created_by' => $admin->id,
    ]);

    Livewire::test(ListEmailCampaigns::class, ['tenant' => $business])
        ->assertCanSeeTableRecords([$campaign])
        ->assertCanNotSeeTableRecords([$otherCampaign]);
});

it('assigns the current business and user when creating a campaign', function (): void {
    $admin = actingAsAdmin();
    $business = Business::factory()->create();
    $business->users()->attach($admin, ['role' => 'owner']);
    Filament::setTenant($business);

    Livewire::test(CreateEmailCampaign::class, ['tenant' => $business])
        ->fillForm([
            'name' => 'New campaign',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(EmailCampaign::query()->where([
        'business_id' => $business->id,
        'created_by' => $admin->id,
        'name' => 'New campaign',
        'status' => 'pending',
    ])->exists())->toBeTrue();
});

it('can optionally assign a campaign when generating an email', function (): void {
    Queue::fake();
    $admin = actingAsAdmin();
    $business = Business::factory()->create();
    $lead = Lead::factory()->create(['business_id' => $business->id]);
    $campaign = EmailCampaign::create([
        'business_id' => $business->id,
        'name' => 'Sales campaign',
        'status' => 'running',
        'created_by' => $admin->id,
    ]);

    Livewire::test(ConversationView::class, ['leadId' => $lead->id])
        ->call('openGenerateEmail')
        ->set('selectedCampaignId', $campaign->id)
        ->call('generateAiDraft')
        ->assertHasNoErrors();

    Queue::assertPushed(GenerateColdEmailJob::class);
    expect(EmailThread::where([
        'lead_id' => $lead->id,
        'campaign_id' => $campaign->id,
    ])->exists())->toBeTrue();
});

it('rejects a campaign from another business when generating an email', function (): void {
    Queue::fake();
    $admin = actingAsAdmin();
    $business = Business::factory()->create();
    $otherBusiness = Business::factory()->create();
    $lead = Lead::factory()->create(['business_id' => $business->id]);
    $campaign = EmailCampaign::create([
        'business_id' => $otherBusiness->id,
        'name' => 'Other campaign',
        'status' => 'running',
        'created_by' => $admin->id,
    ]);

    Livewire::test(ConversationView::class, ['leadId' => $lead->id])
        ->call('openGenerateEmail')
        ->set('selectedCampaignId', $campaign->id)
        ->call('generateAiDraft')
        ->assertHasErrors(['selectedCampaignId']);

    Queue::assertNothingPushed();
});

it('creates a new manual conversation with an optional campaign', function (): void {
    $admin = actingAsAdmin();
    $business = Business::factory()->create();
    $lead = Lead::factory()->create(['business_id' => $business->id]);
    $campaign = EmailCampaign::create([
        'business_id' => $business->id,
        'name' => 'Follow-up campaign',
        'status' => 'running',
        'created_by' => $admin->id,
    ]);

    Livewire::test(ConversationView::class, ['leadId' => $lead->id])
        ->set('selectedCampaignId', $campaign->id)
        ->set('manualReplySubject', 'Hello')
        ->set('manualReplyBody', 'New conversation body')
        ->call('saveManualReply')
        ->assertHasNoErrors();

    $thread = $lead->threads()->sole();

    expect($thread->campaign_id)->toBe($campaign->id)
        ->and($thread->messages()->count())->toBe(1);
});
