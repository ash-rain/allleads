<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class DownloadOpenStreetMapCategories extends Command
{
    private const DEFAULT_PRESETS_URL =
        'https://raw.githubusercontent.com/openstreetmap/id-tagging-schema/main/dist/presets.json';

    private const DEFAULT_TRANSLATIONS_URL =
        'https://raw.githubusercontent.com/openstreetmap/id-tagging-schema/main/dist/translations/en.json';

    private const CATEGORY_KEYS = [
        'amenity',
        'craft',
        'healthcare',
        'industrial',
        'leisure',
        'man_made',
        'office',
        'shop',
        'tourism',
    ];

    protected $signature = 'osm:download-categories
        {--output= : Output path (defaults to resources/data/osm-business-categories.json)}
        {--presets-url= : URL of the OpenStreetMap presets JSON}
        {--translations-url= : URL of the OpenStreetMap English translations JSON}';

    protected $description = 'Download the complete OSM business category catalog';

    public function handle(): int
    {
        $presetsUrl = (string) ($this->option('presets-url') ?: self::DEFAULT_PRESETS_URL);
        $translationsUrl = (string) ($this->option('translations-url') ?: self::DEFAULT_TRANSLATIONS_URL);
        $output = (string) ($this->option('output') ?: resource_path('data/osm-business-categories.json'));

        $presets = Http::timeout(30)
            ->connectTimeout(10)
            ->get($presetsUrl)
            ->throw()
            ->json();
        $translations = Http::timeout(30)
            ->connectTimeout(10)
            ->get($translationsUrl)
            ->throw()
            ->json();

        $categories = $this->categories($presets, $translations);
        $json = json_encode(
            $categories,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        );

        File::ensureDirectoryExists(dirname($output));
        File::put($output, $json.PHP_EOL);

        $this->components->info("Downloaded {$categories->count()} OSM business categories to {$output}.");

        return self::SUCCESS;
    }

    /**
     * @param  mixed  $presets
     * @param  mixed  $translations
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private function categories(mixed $presets, mixed $translations): \Illuminate\Support\Collection
    {
        if (! is_array($presets) || ! is_array($translations)) {
            throw new RuntimeException('OpenStreetMap returned an invalid category response');
        }

        $englishPresets = $translations['en']['presets']['presets'] ?? null;

        if (! is_array($englishPresets)) {
            throw new RuntimeException('OpenStreetMap English preset translations are missing');
        }

        return collect($presets)
            ->map(function (mixed $preset, string $identifier) use ($englishPresets): ?array {
                if (! is_array($preset)
                    || str_starts_with($identifier, '@')
                    || ($preset['searchable'] ?? true) === false) {
                    return null;
                }

                $tags = $preset['tags'] ?? null;
                $geometry = $preset['geometry'] ?? [];
                $fields = array_merge($preset['fields'] ?? [], $preset['moreFields'] ?? []);
                $translation = $englishPresets[$identifier] ?? null;

                if (! is_array($tags)
                    || ! is_array($geometry)
                    || ! is_array($fields)
                    || ! is_array($translation)
                    || ! is_string($translation['name'] ?? null)
                    || ! array_intersect($geometry, ['point', 'area'])
                    || ! array_intersect($fields, ['phone', 'website'])) {
                    return null;
                }

                if (! array_intersect(array_keys($tags), self::CATEGORY_KEYS)) {
                    return null;
                }

                $categoryTags = collect($tags)
                    ->filter(fn (mixed $value, string $key): bool => ! str_starts_with($key, '@')
                        && is_string($value)
                        && ! in_array($value, ['', '*', 'yes', 'no'], true))
                    ->all();

                if ($categoryTags === []) {
                    return null;
                }

                return [
                    'label' => $translation['name'],
                    'tags' => $categoryTags,
                    'aliases' => $translation['aliases'] ?? [],
                    'terms' => $translation['terms'] ?? [],
                ];
            })
            ->filter()
            ->unique(fn (array $category): string => json_encode($category['tags'], JSON_THROW_ON_ERROR))
            ->sortBy('label', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
    }
}
