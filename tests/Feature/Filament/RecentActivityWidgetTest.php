<?php

use App\Filament\Resources\LeadResource\Pages\ViewLead;
use App\Filament\Widgets\RecentActivityWidget;
use App\Models\Business;
use App\Models\Lead;
use App\Models\LeadActivity;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function (): void {
    set_error_handler(
        fn (int $level): bool => in_array($level, [E_DEPRECATED, E_USER_DEPRECATED], true),
    );
});

afterEach(function (): void {
    restore_error_handler();
});

it('links recent activity to the tenant lead view', function (): void {
    $admin = actingAsAdmin();
    $business = Business::factory()->create();
    $business->users()->attach($admin, ['role' => 'owner']);
    Filament::setTenant($business);

    $lead = Lead::factory()->forBusiness($business)->create();
    $activity = LeadActivity::record($lead, 'created');
    $url = ViewLead::getUrl(['record' => $lead->id], tenant: $business);

    Livewire::test(RecentActivityWidget::class)
        ->assertCanSeeTableRecords([$activity])
        ->assertSeeHtml('href="'.$url.'"');
});

it('does not show activity from another business', function (): void {
    $admin = actingAsAdmin();
    $business = Business::factory()->create();
    $otherBusiness = Business::factory()->create();
    $business->users()->attach($admin, ['role' => 'owner']);
    $otherBusiness->users()->attach($admin, ['role' => 'owner']);
    Filament::setTenant($business);

    $visibleLead = Lead::factory()->forBusiness($business)->create();
    $hiddenLead = Lead::factory()->forBusiness($otherBusiness)->create();
    $visibleActivity = LeadActivity::record($visibleLead, 'created');
    $hiddenActivity = LeadActivity::record($hiddenLead, 'created');

    Livewire::test(RecentActivityWidget::class)
        ->assertCanSeeTableRecords([$visibleActivity])
        ->assertCanNotSeeTableRecords([$hiddenActivity]);
});
