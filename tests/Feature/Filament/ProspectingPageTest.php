<?php

use App\Filament\Pages\Prospecting;
use App\Jobs\ImportProspectingResultsJob;
use App\Jobs\RunProspectingSearchJob;
use App\Models\Business;
use App\Models\Playbook;
use App\Models\ProspectingResult;
use App\Models\ProspectingSession;
use App\Models\Territory;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

it('offers common business categories while accepting a custom category', function (): void {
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
        ->assertFormFieldExists(
            'search_query',
            'searchForm',
            fn (TextInput $field): bool => in_array('Dentist', $field->getDatalistOptions() ?? [], true)
                && in_array('Plumber', $field->getDatalistOptions() ?? [], true),
        )
        ->set('territory_id', $territory->id)
        ->set('search_query', 'Solar panel installer')
        ->call('startSearch')
        ->assertHasNoErrors();

    expect(ProspectingSession::where('business_id', $business->id)->sole()->search_query)
        ->toBe('Solar panel installer');
});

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

it('selects and clears results for the active session', function (): void {
    $admin = actingAsAdmin();
    $business = Business::factory()->create();
    $business->users()->attach($admin, ['role' => 'owner']);
    $territory = Territory::factory()->forBusiness($business)->createdBy($admin)->create();
    $session = ProspectingSession::factory()
        ->forTerritory($territory)
        ->completed()
        ->create(['created_by' => $admin->id]);
    $results = ProspectingResult::factory()->forSession($session)->count(3)->create();
    Filament::setTenant($business);

    Livewire::test(Prospecting::class, ['tenant' => $business])
        ->call('loadSession', $session->id)
        ->call('selectAll')
        ->assertSet('selectedResultIds', $results->pluck('id')->all());

    expect($session->results()->where('status', ProspectingResult::STATUS_SELECTED)->count())->toBe(3);

    Livewire::test(Prospecting::class, ['tenant' => $business])
        ->call('loadSession', $session->id)
        ->assertSet('selectedResultIds', $results->pluck('id')->all())
        ->call('clearSelection')
        ->assertSet('selectedResultIds', []);

    expect($session->results()->where('status', ProspectingResult::STATUS_NEW)->count())->toBe(3);
});

it('reconciles filtered result counts when loading a session', function (): void {
    $admin = actingAsAdmin();
    $business = Business::factory()->create();
    $business->users()->attach($admin, ['role' => 'owner']);
    $territory = Territory::factory()->forBusiness($business)->createdBy($admin)->create();
    $session = ProspectingSession::factory()
        ->forTerritory($territory)
        ->completed()
        ->create([
            'created_by' => $admin->id,
            'result_count' => 3,
        ]);
    ProspectingResult::factory()
        ->forSession($session)
        ->dismissed()
        ->count(3)
        ->create();
    Filament::setTenant($business);

    Livewire::test(Prospecting::class, ['tenant' => $business])
        ->call('loadSession', $session->id)
        ->assertSee('0 '.trans_choice('prospecting.results_found', 0))
        ->assertSee('3 '.__('prospecting.filtered_out'))
        ->assertSee(__('prospecting.no_results'));

    expect($session->fresh())
        ->result_count->toBe(0)
        ->dismissed_count->toBe(3);
});

it('opens the import modal and dispatches only active session results', function (): void {
    Queue::fake();

    $admin = actingAsAdmin();
    $business = Business::factory()->create();
    $business->users()->attach($admin, ['role' => 'owner']);
    $territory = Territory::factory()->forBusiness($business)->createdBy($admin)->create();
    $session = ProspectingSession::factory()
        ->forTerritory($territory)
        ->completed()
        ->create(['created_by' => $admin->id]);
    $result = ProspectingResult::factory()->forSession($session)->create();
    Filament::setTenant($business);

    Livewire::test(Prospecting::class, ['tenant' => $business])
        ->call('loadSession', $session->id)
        ->call('toggleResult', $result->id)
        ->call('openImportModal')
        ->assertDispatched('open-modal', id: 'import-modal')
        ->call('importSelected')
        ->assertDispatched('close-modal', id: 'import-modal')
        ->assertSet('selectedResultIds', []);

    Queue::assertPushed(
        ImportProspectingResultsJob::class,
        fn (ImportProspectingResultsJob $job): bool => $job->sessionId === $session->id
            && $job->resultIds === [$result->id],
    );
});
