<?php

use App\DataTransferObjects\NormalisedBusiness;
use App\DataTransferObjects\ProspectingSearchCriteria;
use App\Models\Business;
use App\Models\IntegrationSetting;
use App\Models\Lead;
use App\Models\User;
use App\Services\Prospecting\OpenStreetMapSource;
use App\Services\Prospecting\SourceManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->user = User::factory()->create();
    Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $this->user->assignRole('admin');
    $this->business = Business::factory()->create();
    $this->business->users()->attach($this->user, ['role' => 'owner']);
});

it('deduplicates businesses by phone number', function (): void {
    $manager = new SourceManager;

    $a = new NormalisedBusiness(
        title: 'Acme Dentist',
        source: 'foursquare',
        sourceId: 'fsq_1',
        phone: '+44 161 123 4567',
        website: 'https://acme-dentist.co.uk',
    );

    $b = new NormalisedBusiness(
        title: 'Acme Dental Practice',
        source: 'osm',
        sourceId: 'node/12345',
        phone: '+44161 123 4567', // Same number, different formatting
    );

    // Use reflection to test the private method
    $reflection = new ReflectionClass($manager);
    $method = $reflection->getMethod('deduplicateBusinesses');
    $method->setAccessible(true);

    $result = $method->invoke($manager, collect([$a, $b]));

    expect($result)->toHaveCount(1);
    // Should keep the one with more data (has website)
    expect($result->first()->website)->toBe('https://acme-dentist.co.uk');
});

it('uses per-business integration settings to enable prospecting sources', function (): void {
    config()->set('services.foursquare.api_key', null);

    IntegrationSetting::create([
        'business_id' => $this->business->id,
        'foursquare_enabled' => true,
        'foursquare_api_key' => 'fsq-user-key',
        'openstreetmap_enabled' => true,
    ]);

    $sources = (new SourceManager)->enabledSources($this->business->fresh());

    expect(collect($sources)->map->identifier()->all())->toBe(['foursquare', 'osm']);
});

it('searches every selected business category', function (): void {
    config()->set('services.foursquare.api_key', 'platform-key');

    Http::fake([
        'https://api.foursquare.com/*' => Http::response(['results' => []]),
        'https://overpass-primary.test/*' => Http::response(['elements' => []]),
    ]);

    config()->set('services.osm.endpoints', ['https://overpass-primary.test/api/interpreter']);

    (new SourceManager)->search(
        $this->business->fresh(),
        new ProspectingSearchCriteria(
            query: 'dentist',
            latitude: 51.5,
            longitude: -0.1,
            radiusKm: 5,
            queries: ['dentist', 'plumber'],
        ),
    );

    Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://api.foursquare.com/')
        && $request['query'] === 'dentist');
    Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://api.foursquare.com/')
        && $request['query'] === 'plumber');
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://overpass-primary.test/api/interpreter'
        && str_contains((string) $request['data'], '["amenity"="dentist"]'));
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://overpass-primary.test/api/interpreter'
        && str_contains((string) $request['data'], '["craft"="plumber"]'));
});

it('honours disabled integrations', function (): void {
    config()->set('services.foursquare.api_key', 'platform-key');

    IntegrationSetting::create([
        'business_id' => $this->business->id,
        'foursquare_enabled' => false,
        'openstreetmap_enabled' => false,
    ]);

    expect((new SourceManager)->enabledSources($this->business->fresh()))->toBeEmpty();
});

it('uses the business-owned keys for external prospecting requests', function (): void {
    $overpassEndpoint = (string) config('services.osm.endpoints.0');

    Http::fake([
        'https://api.foursquare.com/*' => Http::response(['results' => []]),
        $overpassEndpoint => Http::response(['elements' => []]),
    ]);

    IntegrationSetting::create([
        'business_id' => $this->business->id,
        'foursquare_api_key' => 'fsq-user-key',
        'openstreetmap_api_key' => 'osm-user-key',
    ]);

    (new SourceManager)->search(
        $this->business->fresh(),
        new ProspectingSearchCriteria('dentist', 51.5, -0.1, 5),
    );

    Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://api.foursquare.com/v3/places/search')
        && $request->hasHeader('Authorization', 'fsq-user-key'));
    Http::assertSent(fn (Request $request): bool => $request->url() === $overpassEndpoint
        && $request->hasHeader('Authorization', 'Bearer osm-user-key'));
});

it('falls back to the platform Foursquare key after a business key is cleared', function (): void {
    config()->set('services.foursquare.api_key', 'platform-key');
    $overpassEndpoint = (string) config('services.osm.endpoints.0');

    Http::fake([
        'https://api.foursquare.com/*' => Http::response(['results' => []]),
        $overpassEndpoint => Http::response(['elements' => []]),
    ]);

    IntegrationSetting::create([
        'business_id' => $this->business->id,
        'foursquare_api_key' => '',
    ]);

    (new SourceManager)->search(
        $this->business->fresh(),
        new ProspectingSearchCriteria('dentist', 51.5, -0.1, 5),
    );

    Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://api.foursquare.com/')
        && $request->hasHeader('Authorization', 'platform-key'));
});

it('fails over to another Overpass endpoint after a connection timeout', function (): void {
    config()->set('services.osm.endpoints', [
        'https://overpass-primary.test/api/interpreter',
        'https://overpass-backup.test/api/interpreter',
    ]);

    Http::preventStrayRequests();
    Http::fake([
        'https://overpass-primary.test/*' => Http::failedConnection('Connection timed out'),
        'https://overpass-backup.test/*' => Http::response([
            'elements' => [[
                'type' => 'node',
                'id' => 123,
                'lat' => 51.5,
                'lon' => -0.1,
                'tags' => ['name' => 'Fallback Dental', 'amenity' => 'dentist'],
            ]],
        ]),
    ]);

    $result = (new OpenStreetMapSource)->search(
        new ProspectingSearchCriteria('dentist', 51.5, -0.1, 5),
    );

    expect($result->businesses)
        ->toHaveCount(1)
        ->and($result->businesses[0]->title)->toBe('Fallback Dental');

    Http::assertSentCount(2);
});

it('uses the first value from multi-valued OSM contact tags', function (): void {
    config()->set('services.osm.endpoints', [
        'https://overpass-primary.test/api/interpreter',
    ]);

    $element = [
        'type' => 'node',
        'id' => 11183798646,
        'lat' => 42.6820128,
        'lon' => 23.2889738,
        'tags' => [
            'name' => 'Geneva',
            'tourism' => 'hotel',
            'phone' => '+359 2 955 3435;+359 2 955 3436;+359 2 955 3455',
            'email' => 'reservations@hotel-geneva.com;manager@hotel-geneva.com',
            'website' => 'https://www.hotel-geneva.com/;https://hotel-geneva.example',
        ],
    ];

    Http::preventStrayRequests();
    Http::fake([
        'https://overpass-primary.test/*' => Http::response(['elements' => [$element]]),
    ]);

    $business = (new OpenStreetMapSource)->search(
        new ProspectingSearchCriteria('hotel', 42.6820128, 23.2889738, 5),
    )->businesses[0];

    expect($business->phone)->toBe('+359 2 955 3435')
        ->and($business->phoneNumbers)->toBe([
            '+359 2 955 3435',
            '+359 2 955 3436',
            '+359 2 955 3455',
        ])
        ->and($business->email)->toBe('reservations@hotel-geneva.com')
        ->and($business->emailAddresses)->toBe([
            'reservations@hotel-geneva.com',
            'manager@hotel-geneva.com',
        ])
        ->and($business->website)->toBe('https://www.hotel-geneva.com/')
        ->and($business->rawData)->toBe($element);
});

it('deduplicates businesses when any secondary phone number matches', function (): void {
    $manager = new SourceManager;

    $a = new NormalisedBusiness(
        title: 'First Result',
        source: 'foursquare',
        phone: '+359 2 111 1111',
        phoneNumbers: ['+359 2 111 1111', '+359 2 222 2222'],
    );
    $b = new NormalisedBusiness(
        title: 'Second Result',
        source: 'osm',
        phone: '+359 2 999 9999',
        phoneNumbers: ['+359 2 999 9999', '+35922222222'],
    );

    $reflection = new ReflectionClass($manager);
    $method = $reflection->getMethod('deduplicateBusinesses');

    expect($method->invoke($manager, collect([$a, $b])))->toHaveCount(1);
});

it('fails over when an Overpass endpoint returns an HTTP 200 error page', function (): void {
    config()->set('services.osm.endpoints', [
        'https://overpass-primary.test/api/interpreter',
        'https://overpass-backup.test/api/interpreter',
    ]);

    Http::preventStrayRequests();
    Http::fake([
        'https://overpass-primary.test/*' => Http::response(
            '<html><body><strong>Error</strong>: database unavailable</body></html>',
        ),
        'https://overpass-backup.test/*' => Http::response(['elements' => []]),
    ]);

    $result = (new OpenStreetMapSource)->search(
        new ProspectingSearchCriteria('restaurant', 51.5, -0.1, 5),
    );

    expect($result->totalFound)->toBe(0);

    Http::assertSentCount(2);
});

it('uses industrial tags for manufacturing searches', function (): void {
    config()->set('services.osm.endpoints', [
        'https://overpass-primary.test/api/interpreter',
    ]);

    Http::preventStrayRequests();
    Http::fake([
        'https://overpass-primary.test/*' => Http::response(['elements' => []]),
    ]);

    (new OpenStreetMapSource)->search(
        new ProspectingSearchCriteria('manufacturing', 42.6191296, 25.3933333, 10),
    );

    Http::assertSent(fn (Request $request): bool => str_contains(
        (string) $request['data'],
        '["man_made"="works"]',
    ));
});

it('uses complete OSM preset tags for specialised categories', function (): void {
    config()->set('services.osm.endpoints', [
        'https://overpass-primary.test/api/interpreter',
    ]);

    Http::preventStrayRequests();
    Http::fake([
        'https://overpass-primary.test/*' => Http::response([
            'elements' => [[
                'type' => 'node',
                'id' => 123,
                'lat' => 51.5,
                'lon' => -0.1,
                'tags' => [
                    'name' => 'Casa Italia',
                    'amenity' => 'restaurant',
                    'cuisine' => 'italian',
                ],
            ]],
        ]),
    ]);

    $result = (new OpenStreetMapSource)->search(
        new ProspectingSearchCriteria('Italian Restaurant', 51.5, -0.1, 5),
    );

    Http::assertSent(fn (Request $request): bool => str_contains(
        (string) $request['data'],
        '["amenity"="restaurant"]["cuisine"="italian"]',
    ));

    expect($result->businesses[0]->category)->toBe('Italian Restaurant');
});

it('reports OSM as unused when every Overpass endpoint fails', function (): void {
    config()->set('services.osm.endpoints', [
        'https://overpass-primary.test/api/interpreter',
    ]);
    IntegrationSetting::create([
        'business_id' => $this->business->id,
        'foursquare_enabled' => false,
        'openstreetmap_enabled' => true,
    ]);

    Http::preventStrayRequests();
    Http::fake([
        'https://overpass-primary.test/*' => Http::failedConnection('Connection timed out'),
    ]);

    $result = (new SourceManager)->search(
        $this->business->fresh(),
        new ProspectingSearchCriteria('dentist', 51.5, -0.1, 5),
    );

    expect($result['businesses'])->toBeEmpty()
        ->and($result['sources_used'])->not->toContain('osm');
});

it('deduplicates businesses by name and proximity', function (): void {
    $manager = new SourceManager;

    $a = new NormalisedBusiness(
        title: 'Manchester Dental Care',
        source: 'foursquare',
        sourceId: 'fsq_2',
        latitude: 53.4808,
        longitude: -2.2426,
    );

    $b = new NormalisedBusiness(
        title: 'manchester dental care', // Same name, different case
        source: 'osm',
        sourceId: 'node/67890',
        latitude: 53.4809,  // ~10m away
        longitude: -2.2425,
    );

    $reflection = new ReflectionClass($manager);
    $method = $reflection->getMethod('deduplicateBusinesses');
    $method->setAccessible(true);

    $result = $method->invoke($manager, collect([$a, $b]));

    expect($result)->toHaveCount(1);
});

it('does not deduplicate businesses with different names at the same location', function (): void {
    $manager = new SourceManager;

    $a = new NormalisedBusiness(
        title: 'Acme Dentist',
        source: 'foursquare',
        sourceId: 'fsq_3',
        latitude: 53.4808,
        longitude: -2.2426,
    );

    $b = new NormalisedBusiness(
        title: 'Bob\'s Bakery',
        source: 'osm',
        sourceId: 'node/99999',
        latitude: 53.4809,
        longitude: -2.2425,
    );

    $reflection = new ReflectionClass($manager);
    $method = $reflection->getMethod('deduplicateBusinesses');
    $method->setAccessible(true);

    $result = $method->invoke($manager, collect([$a, $b]));

    expect($result)->toHaveCount(2);
});

it('computes signals correctly for a business without a website', function (): void {
    $manager = new SourceManager;

    $business = new NormalisedBusiness(
        title: 'No Website Business',
        source: 'foursquare',
        sourceId: 'fsq_4',
        reviewRating: 2.0,
        reviewCount: 5,
    );

    $signals = $manager->computeSignals($business, $this->business->id);

    expect($signals)->toContain('no_website');
    expect($signals)->toContain('low_rating');
    expect($signals)->toContain('low_reviews');
});

it('detects existing leads as duplicates in signals', function (): void {
    $manager = new SourceManager;

    Lead::factory()->forBusiness($this->business)->create([
        'phone' => '01onal234567',
        'title' => 'Existing Business',
    ]);

    $business = new NormalisedBusiness(
        title: 'Existing Business',
        source: 'foursquare',
        sourceId: 'fsq_5',
        phone: '01onal234567',
    );

    $signals = $manager->computeSignals($business, $this->business->id);

    expect($signals)->toContain('already_a_lead');
});

it('detects no_https signal', function (): void {
    $manager = new SourceManager;

    $business = new NormalisedBusiness(
        title: 'HTTP Business',
        source: 'foursquare',
        sourceId: 'fsq_6',
        website: 'http://old-website.com',
    );

    $signals = $manager->computeSignals($business, $this->business->id);

    expect($signals)->toContain('no_https');
    expect($signals)->not->toContain('no_website');
});
