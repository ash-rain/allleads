<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IntegrationSetting extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_id',
        'foursquare_enabled',
        'foursquare_api_key',
        'openstreetmap_enabled',
        'openstreetmap_api_key',
    ];

    protected $attributes = [
        'foursquare_enabled' => true,
        'openstreetmap_enabled' => true,
    ];

    protected function casts(): array
    {
        return [
            'foursquare_enabled' => 'boolean',
            'openstreetmap_enabled' => 'boolean',
            'foursquare_api_key' => 'encrypted',
            'openstreetmap_api_key' => 'encrypted',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function isEnabled(string $source): bool
    {
        return (bool) match ($source) {
            'foursquare' => $this->foursquare_enabled,
            'osm', 'openstreetmap' => $this->openstreetmap_enabled,
            default => true,
        };
    }

    public function apiKeyFor(string $source): string
    {
        return (string) match ($source) {
            'foursquare' => $this->foursquare_api_key,
            'osm', 'openstreetmap' => $this->openstreetmap_api_key,
            default => '',
        };
    }
}
