<?php

namespace Database\Seeders;

use App\Models\Playbook;
use Illuminate\Database\Seeder;

class PlaybookSeeder extends Seeder
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public static function defaults(): array
    {
        return [
            [
                'name' => 'Web Dev Prospects',
                'filters' => ['no_website' => true, 'rating_min' => 4.5],
                'sort_order' => 1,
            ],
            [
                'name' => 'High-Value No Website',
                'filters' => ['no_website' => true, 'rating_min' => 4.0],
                'sort_order' => 2,
            ],
            [
                'name' => 'Email-Ready Leads',
                'filters' => ['has_email' => true, 'rating_min' => 4.0],
                'sort_order' => 3,
            ],
            [
                'name' => 'Quick Wins',
                'filters' => ['has_email' => true, 'no_website' => true, 'rating_min' => 4.5],
                'sort_order' => 4,
            ],
            [
                'name' => 'Local Gems',
                'filters' => ['rating_min' => 4.8],
                'sort_order' => 5,
            ],
            [
                'name' => 'Contactable Leads',
                'filters' => ['has_email' => true],
                'sort_order' => 6,
            ],
            [
                'name' => 'No Online Presence',
                'filters' => ['no_website' => true],
                'sort_order' => 7,
            ],
        ];
    }

    public function run(): void
    {
        foreach (static::defaults() as $data) {
            Playbook::query()
                ->whereNotNull('business_id')
                ->where('name', $data['name'])
                ->get()
                ->filter(fn (Playbook $playbook): bool => $playbook->filters === $data['filters'])
                ->each->delete();

            Playbook::query()->updateOrCreate(
                ['business_id' => null, 'name' => $data['name']],
                array_merge($data, ['is_active' => true])
            );
        }
    }
}
