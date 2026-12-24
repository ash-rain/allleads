<?php

namespace App\Support;

use Illuminate\Support\Facades\File;
use JsonException;
use RuntimeException;

class OpenStreetMapCategories
{
    /**
     * @var array<string, array<int, string>>
     */
    private const LEGACY_ALIASES = [
        'Accountant Office' => ['accountant'],
        'Bakery' => ['baker'],
        'Beauty Shop' => ['beauty', 'salon', 'beauty salon'],
        'Car Repair Shop' => ['car repair', 'garage', 'mechanic'],
        'Factory' => ['manufacturing', 'manufacturer'],
        'Gym / Fitness Center' => ['fitness', 'fitness center'],
        'Insurance Office' => ['insurance'],
        'Pharmacy Counter' => ['pharmacy'],
        'Veterinary' => ['vet', 'veterinarian'],
    ];

    /**
     * @var array<int, array{
     *     label: string,
     *     tags: array<string, string>,
     *     aliases?: array<int, string>,
     *     terms?: array<int, string>
     * }>|null
     */
    private static ?array $categories = null;

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(static::all())
            ->mapWithKeys(fn (array $category): array => [
                $category['label'] => $category['label'],
            ])
            ->all();
    }

    /**
     * @return array<int, array{
     *     label: string,
     *     tags: array<string, string>,
     *     aliases?: array<int, string>,
     *     terms?: array<int, string>
     * }>
     */
    public static function all(): array
    {
        if (static::$categories !== null) {
            return static::$categories;
        }

        $path = resource_path('data/osm-business-categories.json');

        if (! File::exists($path)) {
            throw new RuntimeException("OpenStreetMap category catalog is missing at {$path}");
        }

        try {
            $categories = json_decode(
                File::get($path),
                associative: true,
                flags: JSON_THROW_ON_ERROR,
            );
        } catch (JsonException $exception) {
            throw new RuntimeException(
                "OpenStreetMap category catalog at {$path} is invalid: {$exception->getMessage()}",
                previous: $exception,
            );
        }

        if (! is_array($categories)) {
            throw new RuntimeException("OpenStreetMap category catalog at {$path} must contain an array");
        }

        return static::$categories = array_values($categories);
    }

    /**
     * @return array<string, string>|null
     */
    public static function tagsFor(string $query): ?array
    {
        $query = static::normalise($query);

        foreach (static::all() as $category) {
            $names = array_merge(
                [$category['label']],
                $category['aliases'] ?? [],
                self::LEGACY_ALIASES[$category['label']] ?? [],
            );

            if (collect($names)->contains(
                fn (string $name): bool => static::normalise($name) === $query,
            )) {
                return $category['tags'];
            }
        }

        $termMatches = collect(static::all())
            ->filter(fn (array $category): bool => collect($category['terms'] ?? [])
                ->contains(
                    fn (string $term): bool => static::normalise($term) === $query,
                ))
            ->values();

        return $termMatches->count() === 1
            ? $termMatches->first()['tags']
            : null;
    }

    /**
     * @return array<string, string>
     */
    public static function search(string $search): array
    {
        $search = static::normalise($search);

        return collect(static::all())
            ->filter(function (array $category) use ($search): bool {
                if ($search === '') {
                    return true;
                }

                $terms = array_merge(
                    [$category['label']],
                    $category['aliases'] ?? [],
                    self::LEGACY_ALIASES[$category['label']] ?? [],
                    $category['terms'] ?? [],
                );

                return collect($terms)->contains(
                    fn (string $term): bool => str_contains(static::normalise($term), $search),
                );
            })
            ->mapWithKeys(fn (array $category): array => [
                $category['label'] => $category['label'],
            ])
            ->all();
    }

    /**
     * @param  array<string, mixed>  $tags
     */
    public static function labelForTags(array $tags): ?string
    {
        $bestMatch = null;
        $bestScore = 0;

        foreach (static::all() as $category) {
            $matches = collect($category['tags'])
                ->every(fn (string $value, string $key): bool => ($tags[$key] ?? null) === $value);

            if (! $matches) {
                continue;
            }

            $score = count($category['tags']);

            if ($score > $bestScore) {
                $bestMatch = $category['label'];
                $bestScore = $score;
            }
        }

        return $bestMatch;
    }

    private static function normalise(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $value = str_replace(['-', '_'], ' ', $value);

        return preg_replace('/\s+/u', ' ', $value) ?? $value;
    }
}
