<?php

namespace App\Support;

class BusinessCategoryOptions
{
    /**
     * @return array<string, string>
     */
    public static function all(): array
    {
        return OpenStreetMapCategories::options();
    }

    /**
     * @return array<string, string>
     */
    public static function search(string $search): array
    {
        $search = trim($search);
        $categories = collect(OpenStreetMapCategories::search($search));

        if ($search !== '' && ! $categories->contains(
            fn (string $category): bool => mb_strtolower($category) === mb_strtolower($search),
        )) {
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
