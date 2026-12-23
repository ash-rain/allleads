<?php

use App\Filament\Resources\LeadResource\Pages\ListLeads;
use App\Filament\Resources\PlaybookResource;
use App\Filament\Resources\PlaybookResource\Pages\CreatePlaybook;
use App\Filament\Resources\PlaybookResource\Pages\EditPlaybook;
use App\Filament\Resources\PlaybookResource\Pages\ListPlaybooks;
use App\Models\Business;
use App\Models\Lead;
use App\Models\Playbook;
use App\Models\Tag;
use App\Support\BusinessCategoryOptions;
use Database\Seeders\PlaybookSeeder;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

// ─── CRUD ─────────────────────────────────────────────────────────────────────

it('can list playbooks', function (): void {
    $admin = actingAsAdmin();
    $business = Business::factory()->create();
    $business->users()->attach($admin, ['role' => 'owner']);
    Filament::setTenant($business);

    $playbook = Playbook::factory()->forBusiness($business)->create(['name' => 'My Playbook']);

    Livewire::test(ListPlaybooks::class, ['tenant' => $business])
        ->assertCanSeeTableRecords([$playbook]);
});

it('can create a playbook', function (): void {
    $admin = actingAsAdmin();
    $business = Business::factory()->create();
    $business->users()->attach($admin, ['role' => 'owner']);
    Filament::setTenant($business);

    Livewire::test(CreatePlaybook::class, ['tenant' => $business])
        ->fillForm([
            'name' => 'Web Dev Prospects',
            'sort_order' => 1,
            'is_active' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Playbook::where('business_id', $business->id)->where('name', 'Web Dev Prospects')->exists())->toBeTrue();
});

it('offers discovery categories in the playbook category selector', function (): void {
    expect(BusinessCategoryOptions::all())
        ->toHaveKey('Dentist', 'Dentist')
        ->and(BusinessCategoryOptions::search('Custom category'))
        ->toHaveKey('Custom category', 'Custom category');
});

it('creates a custom playbook tag for the current business', function (): void {
    $business = Business::factory()->create();
    Filament::setTenant($business);
    Tag::factory()->create(['slug' => 'priority']);

    $tagId = PlaybookResource::createTag([
        'name' => 'Priority',
        'color' => '#ff0000',
    ]);

    $tag = Tag::findOrFail($tagId);

    expect($tag->business_id)->toBe($business->id)
        ->and($tag->name)->toBe('Priority')
        ->and($tag->slug)->toBe('priority-2')
        ->and($tag->color)->toBe('#ff0000');
});

it('requires a name when creating a playbook', function (): void {
    $admin = actingAsAdmin();
    $business = Business::factory()->create();
    $business->users()->attach($admin, ['role' => 'owner']);
    Filament::setTenant($business);

    Livewire::test(CreatePlaybook::class, ['tenant' => $business])
        ->fillForm(['name' => ''])
        ->call('create')
        ->assertHasFormErrors(['name' => 'required']);
});

it('can edit a playbook name', function (): void {
    $admin = actingAsAdmin();
    $business = Business::factory()->create();
    $business->users()->attach($admin, ['role' => 'owner']);
    Filament::setTenant($business);

    $playbook = Playbook::factory()->forBusiness($business)->create(['name' => 'Old Name']);

    Livewire::test(EditPlaybook::class, ['record' => $playbook->id, 'tenant' => $business])
        ->fillForm(['name' => 'Updated Name'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($playbook->fresh()->name)->toBe('Updated Name');
});

it('can toggle a playbook inactive', function (): void {
    $admin = actingAsAdmin();
    $business = Business::factory()->create();
    $business->users()->attach($admin, ['role' => 'owner']);
    Filament::setTenant($business);

    $playbook = Playbook::factory()->forBusiness($business)->create(['is_active' => true]);

    Livewire::test(EditPlaybook::class, ['record' => $playbook->id, 'tenant' => $business])
        ->fillForm(['is_active' => false])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($playbook->fresh()->is_active)->toBeFalse();
});

it('shows global and current-business playbooks but not another business playbooks', function (): void {
    $admin = actingAsAdmin();
    $business = Business::factory()->create();
    $otherBusiness = Business::factory()->create();
    $business->users()->attach($admin, ['role' => 'owner']);
    Filament::setTenant($business);

    $myPlaybook = Playbook::factory()->forBusiness($business)->create();
    $globalPlaybook = Playbook::factory()->global()->create();
    $otherPlaybook = Playbook::factory()->forBusiness($otherBusiness)->create();

    Livewire::test(ListPlaybooks::class, ['tenant' => $business])
        ->assertCanSeeTableRecords([$myPlaybook, $globalPlaybook])
        ->assertCanNotSeeTableRecords([$otherPlaybook]);
});

it('seeds one set of global playbooks for all businesses', function (): void {
    Business::factory()->count(2)->create();

    (new PlaybookSeeder)->run();

    $globalPlaybooks = Playbook::whereNull('business_id')->get();

    expect($globalPlaybooks)->toHaveCount(count(PlaybookSeeder::defaults()))
        ->and(Playbook::whereNotNull('business_id')
            ->whereIn('name', collect(PlaybookSeeder::defaults())->pluck('name'))
            ->count())->toBe(0);
});

it('prevents global playbooks from being edited or deleted', function (): void {
    $admin = actingAsAdmin();
    $business = Business::factory()->create();
    $business->users()->attach($admin, ['role' => 'owner']);
    Filament::setTenant($business);
    $globalPlaybook = Playbook::factory()->global()->create();

    expect(Gate::forUser($admin)->denies('update', $globalPlaybook))->toBeTrue()
        ->and(Gate::forUser($admin)->denies('delete', $globalPlaybook))->toBeTrue();

    Livewire::test(EditPlaybook::class, ['record' => $globalPlaybook->id, 'tenant' => $business])
        ->assertForbidden();
});

// ─── HasPlaybooks on ListLeads ─────────────────────────────────────────────────

it('filters leads when a playbook is selected', function (): void {
    $admin = actingAsAdmin();
    $business = Business::factory()->create();
    $business->users()->attach($admin, ['role' => 'owner']);
    Filament::setTenant($business);

    $matchingLead = Lead::factory()->create([
        'business_id' => $business->id,
        'website' => null,
        'review_rating' => 4.8,
    ]);

    $nonMatchingLead = Lead::factory()->create([
        'business_id' => $business->id,
        'website' => 'https://example.com',
        'review_rating' => 4.8,
    ]);

    $playbook = Playbook::factory()->forBusiness($business)->withFilters([
        'no_website' => true,
    ])->create();

    Livewire::test(ListLeads::class, ['tenant' => $business])
        ->call('applyPlaybook', $playbook->id)
        ->assertCanSeeTableRecords([$matchingLead])
        ->assertCanNotSeeTableRecords([$nonMatchingLead]);
});

it('filters leads with a global playbook', function (): void {
    $admin = actingAsAdmin();
    $business = Business::factory()->create();
    $business->users()->attach($admin, ['role' => 'owner']);
    Filament::setTenant($business);
    $matchingLead = Lead::factory()->create([
        'business_id' => $business->id,
        'website' => null,
    ]);
    $nonMatchingLead = Lead::factory()->create([
        'business_id' => $business->id,
        'website' => 'https://example.com',
    ]);
    $playbook = Playbook::factory()->global()->withFilters(['no_website' => true])->create();

    Livewire::test(ListLeads::class, ['tenant' => $business])
        ->call('applyPlaybook', $playbook->id)
        ->assertCanSeeTableRecords([$matchingLead])
        ->assertCanNotSeeTableRecords([$nonMatchingLead]);
});

it('ignores a playbook owned by another business', function (): void {
    $admin = actingAsAdmin();
    $business = Business::factory()->create();
    $otherBusiness = Business::factory()->create();
    $business->users()->attach($admin, ['role' => 'owner']);
    Filament::setTenant($business);
    $lead = Lead::factory()->create([
        'business_id' => $business->id,
        'website' => 'https://example.com',
    ]);
    $otherPlaybook = Playbook::factory()
        ->forBusiness($otherBusiness)
        ->withFilters(['no_website' => true])
        ->create();

    Livewire::test(ListLeads::class, ['tenant' => $business])
        ->call('applyPlaybook', $otherPlaybook->id)
        ->assertCanSeeTableRecords([$lead]);
});

it('clears filter when playbook is set to null', function (): void {
    $admin = actingAsAdmin();
    $business = Business::factory()->create();
    $business->users()->attach($admin, ['role' => 'owner']);
    Filament::setTenant($business);

    $lead1 = Lead::factory()->create(['business_id' => $business->id, 'website' => null]);
    $lead2 = Lead::factory()->create(['business_id' => $business->id, 'website' => 'https://example.com']);

    $playbook = Playbook::factory()->forBusiness($business)->withFilters([
        'no_website' => true,
    ])->create();

    Livewire::test(ListLeads::class, ['tenant' => $business])
        ->call('applyPlaybook', $playbook->id)
        ->assertCanSeeTableRecords([$lead1])
        ->assertCanNotSeeTableRecords([$lead2])
        ->call('applyPlaybook', null)
        ->assertCanSeeTableRecords([$lead1, $lead2]);
});
