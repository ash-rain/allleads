<?php

namespace App\Support;

class BusinessCategoryOptions
{
    /**
     * @return array<string, string>
     */
    public static function all(): array
    {
        return static::labels(__('prospecting.business_categories'));
    }

    /**
     * @return array<string, string>
     */
    public static function search(string $search): array
    {
        $search = trim($search);
        $categories = collect(__('prospecting.business_categories'))
            ->filter(fn (string $category): bool => str_contains(
                mb_strtolower($category),
                mb_strtolower($search),
            ))
            ->mapWithKeys(fn (string $category): array => [$category => $category]);

        if ($search !== '' && ! $categories->has($search)) {
            $categories->put($search, $search);
        }

        return $categories->all();
    }

    /**
     * @param  array<int|string, string>  $values
     * @return array<string, string>
     */
    public static function labels(array $values): array
    {
        return collect($values)
            ->filter()
            ->unique()
            ->mapWithKeys(fn (string $value): array => [$value => $value])
            ->all();
    }
}
