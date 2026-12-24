<?php

use App\DataTransferObjects\ProspectingSearchCriteria;
use App\Filament\Pages\Prospecting;
use App\Jobs\ImportProspectingResultsJob;
use App\Jobs\RunProspectingSearchJob;
use App\Models\Business;
use App\Models\Playbook;
use App\Models\ProspectingResult;
use App\Models\ProspectingSession;
use App\Models\Tag;
use App\Models\Territory;
use Database\Seeders\PlaybookSeeder;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

it('selects the most recent territory by default', function (): void {
    $admin = actingAsAdmin();
    $business = Business::factory()->create();
    $business->users()->attach($admin, ['role' => 'owner']);
    Territory::factory()
        ->forBusiness($business)
        ->createdBy($admin)
        ->create(['created_at' => now()->subDay()]);
    $newestTerritory = Territory::factory()
        ->forBusiness($business)
        ->createdBy($admin)
        ->create(['created_at' => now()]);
    Filament::setTenant($business);

    Livewire::test(Prospecting::class, ['tenant' => $business])
        ->assertSet('territory_id', $newestTerritory->id);
});

it('separates discovery from recent search results and switches after submitting', function (): void {
    Queue::fake();

    $admin = actingAsAdmin();
    $business = Business::factory()->create();
    $business->users()->attach($admin, ['role' => 'owner']);
    $territory = Territory::factory()
        ->forBusiness($business)
        ->createdBy($admin)
        ->create();
    $recentSession = ProspectingSession::factory()
        ->forTerritory($territory)
        ->completed()
        ->create([
            'created_by' => $admin->id,
            'search_query' => 'Existing search',
        ]);
    Filament::setTenant($business);

    Livewire::test(Prospecting::class, ['tenant' => $business])
        ->assertSet('activeTab', 'discover')
        ->assertSee(__('prospecting.discover_tab'))
        ->assertSee(__('prospecting.search_results_tab'))
        ->assertSee(__('prospecting.new_search'))
        ->assertDontSee($recentSession->search_query)
        ->call('setTab', 'results')
        ->assertSet('activeTab', 'results')
        ->assertSee(__('prospecting.recent_sessions'))
        ->assertSee($recentSession->search_query)
        ->assertDontSee(__('prospecting.new_search'))
        ->call('setTab', 'discover')
        ->set('territory_id', $territory->id)
        ->set('search_queries', ['New search', 'Second search'])
        ->call('startSearch')
        ->assertSet('activeTab', 'results')
        ->assertSet('activeSessionId', ProspectingSession::where('search_query', 'New search, Second search')->value('id'));
});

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
            'search_queries',
            'searchForm',
            fn (Select $field): bool => $field->isMultiple()
                && $field->isSearchable()
                && $field->getOptions()['Dentist'] === 'Dentist'
                && $field->getOptions()['Plumber'] === 'Plumber'
                && $field->getOptions()['Nail Salon'] === 'Nail Salon'
                && $field->getOptions()['Physical Therapist'] === 'Physical Therapist',
        )
        ->set('territory_id', $territory->id)
        ->set('search_queries', ['Solar panel installer', 'Roofing contractor'])
        ->call('startSearch')
        ->assertHasNoErrors();

    $session = ProspectingSession::where('business_id', $business->id)->sole();

    expect($session->search_query)->toBe('Solar panel installer, Roofing contractor')
        ->and($session->filters['search_queries'])->toBe(['Solar panel installer', 'Roofing contractor'])
        ->and(ProspectingSearchCriteria::fromSession($session->load('territory'))->queries())
        ->toBe(['Solar panel installer', 'Roofing contractor']);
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
            'has_phone' => true,
            'rating_min' => 4.5,
            'rating_max' => 4.9,
            'categories' => ['restaurant', 'cafe'],
        ])
        ->create();
    Filament::setTenant($business);

    Livewire::test(Prospecting::class, ['tenant' => $business])
        ->assertFormFieldDoesNotExist('categories', 'searchForm')
        ->set('territory_id', $territory->id)
        ->set('search_queries', ['restaurant'])
        ->set('selectedPlaybookId', $playbook->id)
        ->assertSet('min_rating', 4.5)
        ->assertSet('max_rating', 4.9)
        ->assertSet('has_website', 0)
        ->assertSet('has_phone', 1)
        ->assertSet('has_email', 1)
        ->assertSet('search_queries', ['restaurant', 'cafe'])
        ->set('min_rating', 4.8)
        ->set('search_queries', ['cafe'])
        ->call('startSearch')
        ->assertHasNoErrors();

    $session = ProspectingSession::where('business_id', $business->id)->sole();

    expect($session->filters)->toBe([
        'min_rating' => 4.8,
        'max_rating' => 4.9,
        'has_website' => false,
        'has_phone' => true,
        'has_email' => true,
        'search_queries' => ['cafe'],
    ]);
    Queue::assertPushed(RunProspectingSearchJob::class);
});

it('fills filters from a global playbook', function (): void {
    Queue::fake();

    $admin = actingAsAdmin();
    $business = Business::factory()->create();
    $business->users()->attach($admin, ['role' => 'owner']);
    $territory = Territory::factory()
        ->forBusiness($business)
        ->createdBy($admin)
        ->create();
    $playbook = Playbook::factory()
        ->global()
        ->withFilters(['no_website' => true, 'rating_min' => 4.5])
        ->create();
    Filament::setTenant($business);

    Livewire::test(Prospecting::class, ['tenant' => $business])
        ->set('territory_id', $territory->id)
        ->set('search_queries', ['restaurant'])
        ->set('selectedPlaybookId', $playbook->id)
        ->assertSet('min_rating', 4.5)
        ->assertSet('has_website', 0)
        ->call('startSearch')
        ->assertHasNoErrors();

    expect(ProspectingSession::where('business_id', $business->id)->sole()->filters)
        ->toMatchArray([
            'min_rating' => 4.5,
            'has_website' => false,
            'search_queries' => ['restaurant'],
        ]);
});

it('offers global and business playbooks in the prospect search dropdown', function (): void {
    $business = Business::factory()->create();
    $otherBusiness = Business::factory()->create();
    $globalPlaybook = Playbook::factory()->global()->create(['is_active' => true]);
    $businessPlaybook = Playbook::factory()->forBusiness($business)->create(['is_active' => true]);
    $otherPlaybook = Playbook::factory()->forBusiness($otherBusiness)->create(['is_active' => true]);
    $inactiveGlobalPlaybook = Playbook::factory()->global()->inactive()->create();
    $inactiveBusinessPlaybook = Playbook::factory()
        ->forBusiness($business)
        ->inactive()
        ->create();
    Filament::setTenant($business);

    $options = (new Prospecting)->getPlaybookOptions();

    expect($options)
        ->toHaveKey($globalPlaybook->id, $globalPlaybook->name)
        ->toHaveKey($businessPlaybook->id, $businessPlaybook->name)
        ->toHaveKey($inactiveGlobalPlaybook->id, $inactiveGlobalPlaybook->name)
        ->not->toHaveKey($otherPlaybook->id)
        ->not->toHaveKey($inactiveBusinessPlaybook->id);
});

it('shows seeded global playbooks in the discovery form field', function (): void {
    $admin = actingAsAdmin();
    $business = Business::factory()->create();
    $business->users()->attach($admin, ['role' => 'owner']);
    (new PlaybookSeeder)->run();
    Filament::setTenant($business);

    Livewire::test(Prospecting::class, ['tenant' => $business])
        ->assertFormFieldExists(
            'selectedPlaybookId',
            'searchForm',
            function (Select $field): bool {
                $options = $field->getOptions();

                return collect(PlaybookSeeder::defaults())
                    ->every(fn (array $default): bool => in_array($default['name'], $options, true));
            },
        );
});

it('creates and selects a playbook from the discovery dropdown', function (): void {
    $admin = actingAsAdmin();
    $business = Business::factory()->create();
    $business->users()->attach($admin, ['role' => 'owner']);
    Filament::setTenant($business);

    Livewire::test(Prospecting::class, ['tenant' => $business])
        ->callFormComponentAction(
            'selectedPlaybookId',
            'createOption',
            [
                'name' => 'Dental outreach',
                'filters' => [
                    'has_website' => false,
                    'rating_min' => 4.5,
                    'categories' => ['Dentist'],
                ],
                'is_active' => true,
            ],
            formName: 'searchForm',
        )
        ->assertHasNoFormErrors(form: 'searchForm')
        ->assertSet('selectedPlaybookId', Playbook::where('name', 'Dental outreach')->value('id'))
        ->assertSet('min_rating', 4.5)
        ->assertSet('has_website', 0)
        ->assertSet('search_queries', ['Dentist']);

    $playbook = Playbook::where('name', 'Dental outreach')->sole();

    expect($playbook->business_id)->toBe($business->id);
});

it('prefills a new playbook with the current discovery criteria', function (): void {
    $admin = actingAsAdmin();
    $business = Business::factory()->create();
    $business->users()->attach($admin, ['role' => 'owner']);
    Filament::setTenant($business);

    Livewire::test(Prospecting::class, ['tenant' => $business])
        ->set('search_queries', ['restaurant', 'hotel'])
        ->set('min_rating', 4.2)
        ->set('max_rating', 4.8)
        ->set('min_reviews', 20)
        ->set('max_reviews', 100)
        ->set('has_website', 0)
        ->set('has_phone', 1)
        ->set('has_email', 1)
        ->mountFormComponentAction(
            'selectedPlaybookId',
            'createOption',
            formName: 'searchForm',
        )
        ->assertFormComponentActionDataSet([
            'filters.categories' => ['restaurant', 'hotel'],
            'filters.rating_min' => 4.2,
            'filters.rating_max' => 4.8,
            'filters.review_count_min' => 20,
            'filters.review_count_max' => 100,
            'filters.has_website' => false,
            'filters.has_phone' => true,
            'filters.has_email' => true,
        ]);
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
        ->set('search_queries', ['plumber', 'electrician'])
        ->set('min_rating', 3.5)
        ->set('max_reviews', 100)
        ->set('has_website', 0)
        ->call('startSearch')
        ->assertHasNoErrors();

    expect(ProspectingSession::where('business_id', $business->id)->sole()->filters)->toBe([
        'min_rating' => 3.5,
        'max_reviews' => 100,
        'has_website' => false,
        'search_queries' => ['plumber', 'electrician'],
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
        ->set('search_queries', ['restaurant'])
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
        ->assertSet('selectedResultIds', $results->pluck('id')->all())
        ->assertDispatched('prospecting-results-updated');

    expect($session->results()->where('status', ProspectingResult::STATUS_SELECTED)->count())->toBe(3);

    Livewire::test(Prospecting::class, ['tenant' => $business])
        ->call('loadSession', $session->id)
        ->assertSet('selectedResultIds', $results->pluck('id')->all())
        ->call('clearSelection')
        ->assertSet('selectedResultIds', [])
        ->assertDispatched('prospecting-results-updated');

    expect($session->results()->where('status', ProspectingResult::STATUS_NEW)->count())->toBe(3);
});

it('selects only results matching a chosen playbook', function (): void {
    $admin = actingAsAdmin();
    $business = Business::factory()->create();
    $business->users()->attach($admin, ['role' => 'owner']);
    $territory = Territory::factory()->forBusiness($business)->createdBy($admin)->create();
    $session = ProspectingSession::factory()
        ->forTerritory($territory)
        ->completed()
        ->create(['created_by' => $admin->id]);
    $matching = ProspectingResult::factory()->forSession($session)->create([
        'website' => null,
        'email' => null,
        'email_addresses' => ['owner@example.com'],
    ]);
    $excluded = ProspectingResult::factory()->forSession($session)->create([
        'website' => 'https://example.com',
        'email' => 'hello@example.com',
    ]);
    $playbook = Playbook::factory()->forBusiness($business)->withFilters([
        'no_website' => true,
        'has_email' => true,
    ])->create();
    Filament::setTenant($business);

    Livewire::test(Prospecting::class, ['tenant' => $business])
        ->call('loadSession', $session->id)
        ->set('resultPlaybookId', $playbook->id)
        ->assertSet('selectedResultIds', [$matching->id])
        ->assertSee(__('prospecting.select_all'))
        ->assertSee(__('prospecting.select_by_playbook'))
        ->assertDontSee(__('prospecting.select_no_website'))
        ->assertDontSee(__('prospecting.select_low_rating'))
        ->assertDontSee(__('prospecting.select_low_reviews'));

    expect($matching->fresh()->status)->toBe(ProspectingResult::STATUS_SELECTED)
        ->and($excluded->fresh()->status)->toBe(ProspectingResult::STATUS_NEW);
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

it('paginates recent searches and shows failed search reasons without result counts', function (): void {
    $admin = actingAsAdmin();
    $business = Business::factory()->create();
    $business->users()->attach($admin, ['role' => 'owner']);
    $territory = Territory::factory()->forBusiness($business)->createdBy($admin)->create();
    $session = ProspectingSession::factory()
        ->forTerritory($territory)
        ->completed()
        ->create(['created_by' => $admin->id]);
    ProspectingSession::factory()
        ->forTerritory($territory)
        ->completed()
        ->count(6)
        ->create(['created_by' => $admin->id]);
    $failedSession = ProspectingSession::factory()
        ->forTerritory($territory)
        ->create([
            'created_by' => $admin->id,
            'status' => ProspectingSession::STATUS_FAILED,
            'error_message' => 'The provider timed out.',
            'result_count' => 1,
        ]);
    Filament::setTenant($business);

    $component = Livewire::test(Prospecting::class, ['tenant' => $business])
        ->call('setTab', 'results');

    expect($component->instance()->getRecentSessions())->toHaveCount(5);

    $component
        ->set('searchesPerPage', 10)
        ->assertSet('searchesPerPage', 10);

    expect($component->instance()->getRecentSessions())->toHaveCount(8);

    $component
        ->call('loadSession', $failedSession->id)
        ->assertSee(__('prospecting.search_failed'))
        ->assertSee('The provider timed out.')
        ->assertDontSee('1 '.__('prospecting.results_found'));
});

it('shows contact and website details for prospecting results', function (): void {
    $admin = actingAsAdmin();
    $business = Business::factory()->create();
    $business->users()->attach($admin, ['role' => 'owner']);
    $territory = Territory::factory()->forBusiness($business)->createdBy($admin)->create();
    $session = ProspectingSession::factory()
        ->forTerritory($territory)
        ->completed()
        ->create(['created_by' => $admin->id]);
    ProspectingResult::factory()
        ->forSession($session)
        ->create([
            'phone' => '+359 2 123 4567',
            'email' => 'hello@example.com',
            'website' => null,
            'category' => 'Accountant',
        ]);
    Filament::setTenant($business);

    Livewire::test(Prospecting::class, ['tenant' => $business])
        ->call('loadSession', $session->id)
        ->assertSee('+359 2 123 4567')
        ->assertSee('hello@example.com')
        ->assertSee(__('prospecting.website_unavailable'))
        ->assertSee('Accountant');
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

it('creates a custom tag from the prospect import modal', function (): void {
    $admin = actingAsAdmin();
    $business = Business::factory()->create();
    $business->users()->attach($admin, ['role' => 'owner']);
    Filament::setTenant($business);

    Livewire::test(Prospecting::class, ['tenant' => $business])
        ->callFormComponentAction(
            'tag_ids',
            'createOption',
            [
                'name' => 'Priority prospect',
                'color' => '#dc2626',
            ],
            formName: 'importForm',
        )
        ->assertHasNoFormErrors(form: 'importForm')
        ->assertSet('tag_ids', [Tag::where('name', 'Priority prospect')->value('id')]);

    expect(Tag::where([
        'name' => 'Priority prospect',
        'business_id' => $business->id,
    ])->exists())->toBeTrue();
});
