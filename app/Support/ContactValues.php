<?php

namespace App\Support;

class ContactValues
{
    /**
     * @return array<int, string>
     */
    public static function parse(mixed $value): array
    {
        $values = is_array($value) ? $value : preg_split('/[;,|\\r\\n]+/', (string) $value);

        return collect($values)
            ->filter(fn (mixed $item): bool => is_string($item) || is_numeric($item))
            ->map(fn (mixed $item): string => trim((string) $item))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @param  array<int, mixed>  $additional
     * @return array<int, string>
     */
    public static function merge(?string $primary, array $additional = []): array
    {
        return collect(self::parse($primary))
            ->concat(self::parse($additional))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }
}
