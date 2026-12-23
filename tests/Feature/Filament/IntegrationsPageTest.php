<?php

use App\Filament\Pages\Integrations;
use App\Models\Business;
use App\Models\IntegrationSetting;
use App\Services\Brevo\BrevoMailService;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

use function Pest\Laravel\mock;

beforeEach(function (): void {
    set_error_handler(
        fn (int $level): bool => in_array($level, [E_DEPRECATED, E_USER_DEPRECATED], true),
    );
});

afterEach(function (): void {
    restore_error_handler();
});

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
        ->set('data.brevo_smtp_key', 'brevo-secret')
        ->set('data.brevo_login_email', 'owner@acme.test')
        ->set('data.brevo_sender_name', 'Acme Sales')
        ->set('data.brevo_sender_email', 'sales@acme.test')
        ->set('data.foursquare_api_key', 'fsq-secret')
        ->set('data.openstreetmap_api_key', 'osm-secret')
        ->call('save')
        ->assertNotified();

    $setting = IntegrationSetting::where('business_id', $business->id)->sole();

    expect($setting->brevo_smtp_key)->toBe('brevo-secret')
        ->and($setting->brevo_login_email)->toBe('owner@acme.test')
        ->and($setting->brevo_sender_name)->toBe('Acme Sales')
        ->and($setting->brevo_sender_email)->toBe('sales@acme.test')
        ->and($setting->foursquare_api_key)->toBe('fsq-secret')
        ->and($setting->openstreetmap_api_key)->toBe('osm-secret');

    $raw = DB::table('integration_settings')->where('business_id', $business->id)->first();

    expect($raw->brevo_smtp_key)->not->toBe('brevo-secret')
        ->and($raw->brevo_login_email)->not->toBe('owner@acme.test')
        ->and($raw->foursquare_api_key)->not->toBe('fsq-secret')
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
        ->set('data.brevo_enabled', false)
        ->set('data.brevo_smtp_key', '')
        ->set('data.foursquare_enabled', false)
        ->set('data.foursquare_api_key', '')
        ->set('data.openstreetmap_enabled', false)
        ->set('data.openstreetmap_api_key', '')
        ->call('save')
        ->assertNotified();

    $setting = IntegrationSetting::where('business_id', $business->id)->sole();

    expect($setting->brevo_enabled)->toBeFalse()
        ->and($setting->brevo_smtp_key)->toBeNull()
        ->and($setting->foursquare_enabled)->toBeFalse()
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

it('tests a configured Brevo key', function (): void {
    $admin = actingAsAdmin();
    $business = Business::factory()->create();
    $business->users()->attach($admin, ['role' => 'owner']);

    mock(BrevoMailService::class)
        ->shouldReceive('testConnection')
        ->once()
        ->with('owner@example.com', 'xsmtpsib-valid-key');

    Livewire::test(Integrations::class, ['tenant' => $business->id])
        ->set('data.brevo_login_email', 'owner@example.com')
        ->set('data.brevo_smtp_key', 'xsmtpsib-valid-key')
        ->call('testConnection', 'brevo')
        ->assertNotified(__('integrations.test_success'));
});

it('reports invalid Brevo SMTP credentials as a failed connection test', function (): void {
    $admin = actingAsAdmin();
    $business = Business::factory()->create();
    $business->users()->attach($admin, ['role' => 'owner']);

    mock(BrevoMailService::class)
        ->shouldReceive('testConnection')
        ->once()
        ->andThrow(new RuntimeException('SMTP authentication failed'));

    Livewire::test(Integrations::class, ['tenant' => $business->id])
        ->set('data.brevo_login_email', 'owner@example.com')
        ->set('data.brevo_smtp_key', 'invalid-smtp-key')
        ->call('testConnection', 'brevo')
        ->assertNotified(
            Notification::make()
                ->title(__('integrations.test_failed'))
                ->body('SMTP authentication failed')
                ->danger()
        );
});
