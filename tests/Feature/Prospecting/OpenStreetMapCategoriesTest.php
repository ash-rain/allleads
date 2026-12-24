<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

it('resolves legacy and newly downloaded OSM category labels', function (): void {
    expect(\App\Support\OpenStreetMapCategories::tagsFor('Beauty Salon'))
        ->toBe(['shop' => 'beauty'])
        ->and(\App\Support\OpenStreetMapCategories::tagsFor('Italian Restaurant'))
        ->toBe(['amenity' => 'restaurant', 'cuisine' => 'italian'])
        ->and(\App\Support\OpenStreetMapCategories::tagsFor('Physical Therapist'))
        ->toBe(['healthcare' => 'physiotherapist']);
});

it('downloads searchable OSM presets as business categories', function (): void {
    Http::preventStrayRequests();
    Http::fake([
        'https://presets.test/osm.json' => Http::response([
            'shop/example' => [
                'geometry' => ['point', 'area'],
                'tags' => ['shop' => 'example', 'service' => 'repair'],
                'fields' => ['name', 'address', 'phone'],
            ],
            'amenity/bench' => [
                'geometry' => ['point'],
                'tags' => ['amenity' => 'bench'],
                'fields' => ['name'],
            ],
            '@template/unused' => [
                'geometry' => ['point'],
                'tags' => ['shop' => 'unused'],
                'fields' => ['name', 'phone'],
            ],
        ]),
        'https://presets.test/en.json' => Http::response([
            'en' => [
                'presets' => [
                    'presets' => [
                        'shop/example' => [
                            'name' => 'Example Repair Shop',
                            'aliases' => ['Example Repair'],
                            'terms' => ['repairs'],
                        ],
                        'amenity/bench' => ['name' => 'Bench'],
                        '@template/unused' => ['name' => 'Unused'],
                    ],
                ],
            ],
        ]),
    ]);

    $output = storage_path('framework/testing/osm-business-categories.json');
    File::delete($output);

    $this->artisan('osm:download-categories', [
        '--presets-url' => 'https://presets.test/osm.json',
        '--translations-url' => 'https://presets.test/en.json',
        '--output' => $output,
    ])->assertSuccessful();

    expect(File::get($output))
        ->toBeJson()
        ->and(json_decode(File::get($output), true, flags: JSON_THROW_ON_ERROR))
        ->toBe([[
            'label' => 'Example Repair Shop',
            'tags' => ['shop' => 'example', 'service' => 'repair'],
            'aliases' => ['Example Repair'],
            'terms' => ['repairs'],
        ]]);

    File::delete($output);
});
