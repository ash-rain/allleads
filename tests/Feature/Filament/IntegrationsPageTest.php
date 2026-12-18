<?php

use App\Filament\Pages\Integrations;
use App\Models\Business;
use App\Models\IntegrationSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

it('renders the integrations settings page', function (): void {
    $admin = actingAsAdmin();
    $business = Business::factory()->create();
    $business->users()->attach($admin, ['role' => 'owner']);

    Livewire::test(Integrations::class, ['tenant' => $business->id])
        ->assertSuccessful();
});

it('saves prospecting keys encrypted for the business', function (): void {
    $admin = actingAsAdmin();
    $business = Business::factory()->create();
    $business->users()->attach($admin, ['role' => 'owner']);

    Livewire::test(Integrations::class, ['tenant' => $business->id])
        ->set('data.foursquare_api_key', 'fsq-secret')
        ->set('data.openstreetmap_api_key', 'osm-secret')
        ->call('save')
        ->assertNotified();

    $setting = IntegrationSetting::where('business_id', $business->id)->sole();

    expect($setting->foursquare_api_key)->toBe('fsq-secret')
        ->and($setting->openstreetmap_api_key)->toBe('osm-secret');

    $raw = DB::table('integration_settings')->where('business_id', $business->id)->first();

    expect($raw->foursquare_api_key)->not->toBe('fsq-secret')
        ->and($raw->openstreetmap_api_key)->not->toBe('osm-secret');
});

it('allows integrations to be disabled and keys to be cleared', function (): void {
    $admin = actingAsAdmin();
    $business = Business::factory()->create();
    $business->users()->attach($admin, ['role' => 'owner']);

    IntegrationSetting::create([
        'business_id' => $business->id,
        'foursquare_api_key' => 'old-foursquare-key',
        'openstreetmap_api_key' => 'old-osm-key',
    ]);

    Livewire::test(Integrations::class, ['tenant' => $business->id])
        ->set('data.foursquare_enabled', false)
        ->set('data.foursquare_api_key', '')
        ->set('data.openstreetmap_enabled', false)
        ->set('data.openstreetmap_api_key', '')
        ->call('save')
        ->assertNotified();

    $setting = IntegrationSetting::where('business_id', $business->id)->sole();

    expect($setting->foursquare_enabled)->toBeFalse()
        ->and($setting->foursquare_api_key)->toBeNull()
        ->and($setting->openstreetmap_enabled)->toBeFalse()
        ->and($setting->openstreetmap_api_key)->toBeNull();
});

it('tests a configured Foursquare key', function (): void {
    $admin = actingAsAdmin();
    $business = Business::factory()->create();
    $business->users()->attach($admin, ['role' => 'owner']);

    Http::fake([
        'https://api.foursquare.com/*' => Http::response(['results' => []]),
    ]);

    Livewire::test(Integrations::class, ['tenant' => $business->id])
        ->set('data.foursquare_api_key', 'fsq-valid-key')
        ->call('testConnection', 'foursquare')
        ->assertNotified(__('integrations.test_success'));
});
