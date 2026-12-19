<?php

use App\Filament\Pages\Prospecting;
use App\Jobs\RunProspectingSearchJob;
use App\Models\Business;
use App\Models\Playbook;
use App\Models\ProspectingSession;
use App\Models\Territory;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

it('fills filters from a playbook and preserves manual overrides', function (): void {
    Queue::fake();

    $admin = actingAsAdmin();
    $business = Business::factory()->create();
    $business->users()->attach($admin, ['role' => 'owner']);
    $territory = Territory::factory()
        ->forBusiness($business)
        ->createdBy($admin)
        ->create();
    $playbook = Playbook::factory()
        ->forBusiness($business)
        ->withFilters([
            'no_website' => true,
            'has_email' => true,
            'rating_min' => 4.5,
            'categories' => ['restaurant', 'cafe'],
        ])
        ->create();
    Filament::setTenant($business);

    Livewire::test(Prospecting::class, ['tenant' => $business])
        ->set('territory_id', $territory->id)
        ->set('search_query', 'restaurant')
        ->set('selectedPlaybookId', $playbook->id)
        ->assertSet('min_rating', 4.5)
        ->assertSet('has_website', 0)
        ->assertSet('has_email', 1)
        ->assertSet('categories', ['restaurant', 'cafe'])
        ->set('min_rating', 4.8)
        ->set('categories', ['cafe'])
        ->call('startSearch')
        ->assertHasNoErrors();

    $session = ProspectingSession::where('business_id', $business->id)->sole();

    expect($session->filters)->toBe([
        'min_rating' => 4.8,
        'has_website' => false,
        'has_email' => true,
        'categories' => ['cafe'],
    ]);
    Queue::assertPushed(RunProspectingSearchJob::class);
});

it('starts a prospecting search with manual filters', function (): void {
    Queue::fake();

    $admin = actingAsAdmin();
    $business = Business::factory()->create();
    $business->users()->attach($admin, ['role' => 'owner']);
    $territory = Territory::factory()
        ->forBusiness($business)
        ->createdBy($admin)
        ->create();
    Filament::setTenant($business);

    Livewire::test(Prospecting::class, ['tenant' => $business])
        ->set('territory_id', $territory->id)
        ->set('search_query', 'plumber')
        ->set('min_rating', 3.5)
        ->set('max_reviews', 100)
        ->set('has_website', 0)
        ->call('startSearch')
        ->assertHasNoErrors();

    expect(ProspectingSession::where('business_id', $business->id)->sole()->filters)->toBe([
        'min_rating' => 3.5,
        'max_reviews' => 100,
        'has_website' => false,
    ]);
});

it('does not allow playbooks from another business', function (): void {
    Queue::fake();

    $admin = actingAsAdmin();
    $business = Business::factory()->create();
    $otherBusiness = Business::factory()->create();
    $business->users()->attach($admin, ['role' => 'owner']);
    $territory = Territory::factory()
        ->forBusiness($business)
        ->createdBy($admin)
        ->create();
    $playbook = Playbook::factory()->forBusiness($otherBusiness)->create();
    Filament::setTenant($business);

    Livewire::test(Prospecting::class, ['tenant' => $business])
        ->set('territory_id', $territory->id)
        ->set('search_query', 'restaurant')
        ->set('selectedPlaybookId', $playbook->id)
        ->call('startSearch')
        ->assertHasErrors(['selectedPlaybookId' => 'exists']);

    expect(ProspectingSession::query()->exists())->toBeFalse();
    Queue::assertNothingPushed();
});
